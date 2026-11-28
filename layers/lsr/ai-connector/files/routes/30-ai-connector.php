<?php

declare(strict_types=1);

/** @var Router $this */

use App\Http\Controllers\AiConnector\Connections;
use App\Http\Controllers\AiConnector\Discovery;
use App\Http\Controllers\AiConnector\Mcp;
use App\Http\Controllers\AiConnector\OAuthAuthorize;
use App\Http\Controllers\AiConnector\OAuthRegister;
use App\Http\Controllers\AiConnector\OAuthToken;
use App\Http\Middleware\EnsureAiConnectorEnabled;
use App\Http\Middleware\RequireLogin;
use Lsr\Core\Routing\Router;

// AI connector. The group is declared here (not in 01-middleware.php) so the layer owns it; while AI_CONNECTOR_ENABLED
// is off it answers 404 for every route below, whatever else the request carries.
$this->middlewareGroup('ai-connector', $this->serviceRef(EnsureAiConnectorEnabled::class));
$this->middlewareGroup('ai-connector-login', $this->serviceRef(RequireLogin::class));

// Machine endpoints: no Inertia, no browser CSRF check (the assistant is not a browser; tokens and PKCE protect them).
$api = $this->group('/')->middlewareAll('ai-connector');
$api->get('.well-known/oauth-protected-resource', [Discovery::class, 'protectedResource'])->name('ai-connector.discovery.resource');
$api->get('.well-known/oauth-protected-resource/mcp', [Discovery::class, 'protectedResource'])->name('ai-connector.discovery.resource.mcp');
$api->get('.well-known/oauth-authorization-server', [Discovery::class, 'authorizationServer'])->name('ai-connector.discovery.server');
$api->post('oauth/register', [OAuthRegister::class, 'register'])->name('ai-connector.register');
$api->post('oauth/token', [OAuthToken::class, 'token'])->name('ai-connector.token');
$api->get('mcp', [Mcp::class, 'handle'])->name('ai-connector.mcp.get');
$api->post('mcp', [Mcp::class, 'handle'])->name('ai-connector.mcp.post');
$api->delete('mcp', [Mcp::class, 'handle'])->name('ai-connector.mcp.delete');

// Pages of a signed-in person.
$pages = $this->group('/')->middlewareAll('ai-connector', 'ai-connector-login', 'web');
$pages->get('oauth/authorize', [OAuthAuthorize::class, 'show'])->name('ai-connector.authorize');
$pages->post('oauth/authorize', [OAuthAuthorize::class, 'decide'])->middleware('csrf')->name('ai-connector.authorize.decide');
$pages->get('settings/assistants', [Connections::class, 'show'])->name('ai-connector.connections');
$pages->post('settings/assistants/revoke', [Connections::class, 'revoke'])->middleware('csrf')->name('ai-connector.connections.revoke');
