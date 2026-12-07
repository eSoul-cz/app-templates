# syntax=docker/dockerfile:1
# The publisher image of the site (ADR-0010; README, "Publisher"): process 1 is the static Go listener of publisher/, which
# idles until the CMS triggers a publish and then runs scripts/publish-build.sh (astro build, verify-dist, install as a
# release). Node runs only during a build. The build context is the repository root:
#
#   docker build -f publisher/Dockerfile --build-arg GIT_COMMIT=$(git rev-parse HEAD) .
#
# The image holds the site's source and node_modules, never a built site and never a secret: the tokens come from the
# environment of the stack, the release script and the CMS's media are mounted by it.

FROM golang:1.27-alpine AS publisher
ENV CGO_ENABLED=0
WORKDIR /src
COPY publisher/ ./
# The image is never built from untested publisher code.
RUN go vet ./... && go test ./... && go build -trimpath -ldflags='-s -w' -o /publisher .

FROM node:26-trixie-slim AS dependencies
RUN npm install --global pnpm@12.21.0
WORKDIR /app
COPY package.json pnpm-lock.yaml pnpm-workspace.yaml ./
RUN --mount=type=cache,id=pnpm-store,target=/root/.local/share/pnpm/store,sharing=shared \
    pnpm install --frozen-lockfile

FROM node:26-trixie-slim
ARG GIT_COMMIT=dev
LABEL org.opencontainers.image.revision=$GIT_COMMIT
# CI=1: the build refuses the committed fixture (src/lib/cms/env.ts). PUBLISHER_COMMIT names the releases.
ENV CI=1 PUBLISHER_COMMIT=$GIT_COMMIT
WORKDIR /app
COPY --from=dependencies /app/node_modules ./node_modules
COPY . .
COPY --from=publisher /publisher /usr/local/bin/publisher
# The build writes dist/ and .astro/ in /app, and its cache (Astro's, and the publisher's state) in node_modules/.astro, a
# volume of the stack. Copied files keep the build context's modes, and a CI checkout can be owner-only (node_modules is
# left out: a mode change would copy it into another layer).
RUN find /app -path /app/node_modules -prune -o -exec chmod a+rX {} + \
    && mkdir -p node_modules/.astro /site \
    && chown node:node /app node_modules/.astro /site
USER node
EXPOSE 8787
# Process 1 without an init process (no `init: true` in the stack): publisher/process.go.
HEALTHCHECK --interval=30s --timeout=5s --start-period=10s CMD ["/usr/local/bin/publisher", "health"]
ENTRYPOINT ["/usr/local/bin/publisher"]
