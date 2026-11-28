import type { Migration } from '../Migrator.ts';

export default {
    id: 3,
    name: 'ai_connector',
    up(db) {
        // Dynamic client registration (RFC 7591): public clients only, redirect URIs as a JSON array.
        db.exec(`
            CREATE TABLE oauth_clients (
                id TEXT PRIMARY KEY,
                name TEXT NOT NULL,
                redirect_uris TEXT NOT NULL,
                created_at INTEGER NOT NULL
            )
        `);
        // Authorization codes live minutes and are used once; only the hash is stored.
        db.exec(`
            CREATE TABLE oauth_codes (
                code_hash TEXT PRIMARY KEY,
                client_id TEXT NOT NULL REFERENCES oauth_clients (id) ON DELETE CASCADE,
                admin_id INTEGER NOT NULL REFERENCES admins (id) ON DELETE CASCADE,
                redirect_uri TEXT NOT NULL,
                scope TEXT NOT NULL,
                code_challenge TEXT NOT NULL,
                resource TEXT,
                expires_at INTEGER NOT NULL
            )
        `);
        // One row per approval = one connected assistant. Access and refresh token are random; only their SHA-256 is stored,
        // so a copy of the database holds no usable token. Revoking clears both hashes (and sets revoked_at).
        db.exec(`
            CREATE TABLE ai_connections (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                client_id TEXT NOT NULL REFERENCES oauth_clients (id) ON DELETE CASCADE,
                admin_id INTEGER NOT NULL REFERENCES admins (id) ON DELETE CASCADE,
                scope TEXT NOT NULL,
                access_hash TEXT UNIQUE,
                access_expires_at INTEGER NOT NULL,
                refresh_hash TEXT UNIQUE,
                refresh_expires_at INTEGER NOT NULL,
                -- The refresh token this one replaced: presenting it again means a leaked copy, and ends the connection.
                previous_refresh_hash TEXT,
                created_at INTEGER NOT NULL,
                last_used_at INTEGER,
                revoked_at INTEGER
            )
        `);
        db.exec('CREATE INDEX ai_connections_admin_id ON ai_connections (admin_id)');
        // The audit log. No foreign keys: it outlives a revoked connection and a removed admin. `arguments` is redacted JSON.
        db.exec(`
            CREATE TABLE ai_tool_calls (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                connection_id INTEGER,
                admin_id INTEGER,
                client_name TEXT NOT NULL,
                tool TEXT NOT NULL,
                status TEXT NOT NULL,
                arguments TEXT NOT NULL,
                message TEXT,
                created_at INTEGER NOT NULL
            )
        `);
        db.exec('CREATE INDEX ai_tool_calls_created_at ON ai_tool_calls (created_at)');
        // What an assistant proposes for the live site. Nothing here is live: a person applies or discards it in the admin.
        // `target_key` ("id:5" for a change of a redirect, "from:/old" for a new one) lets a second proposal replace the first.
        db.exec(`
            CREATE TABLE ai_pending_changes (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                kind TEXT NOT NULL,
                target_key TEXT NOT NULL,
                redirect_id INTEGER,
                payload TEXT NOT NULL,
                status TEXT NOT NULL CHECK (status IN ('pending', 'applied', 'discarded')),
                connection_id INTEGER,
                admin_id INTEGER,
                client_name TEXT NOT NULL,
                created_at INTEGER NOT NULL,
                updated_at INTEGER NOT NULL,
                decided_at INTEGER,
                decided_by INTEGER
            )
        `);
        db.exec("CREATE UNIQUE INDEX ai_pending_changes_target ON ai_pending_changes (kind, target_key) WHERE status = 'pending'");
    },
} satisfies Migration;
