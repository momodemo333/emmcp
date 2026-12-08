<?php
/* Copyright (C) 2026 E-dem
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * \file    oauth.php
 * \ingroup emmcp
 * \brief   OAuth 2.1 authorization server front controller for the MCP endpoint.
 *
 * Routes (via PATH_INFO, e.g. /custom/emmcp/oauth.php/token):
 *   GET  /.well-known/openid-configuration        AS metadata (RFC 8414 / OIDC flavor)
 *   GET  /.well-known/oauth-authorization-server  AS metadata (RFC 8414)
 *   GET  /.well-known/oauth-protected-resource    Protected Resource Metadata (RFC 9728)
 *   POST /register                                Dynamic Client Registration (RFC 7591)
 *   GET  /authorize                               Authorization endpoint (Dolibarr login + consent)
 *   POST /authorize                               Consent form submission
 *   POST /token                                   Token endpoint (code exchange + refresh, PKCE S256)
 *
 * Discovery note: the issuer is this file's URL (it has a path component),
 * so per the MCP authorization spec clients fall back to the path-appended
 * form {issuer}/.well-known/openid-configuration — which lands here through
 * PATH_INFO without requiring anything at the domain root.
 */

// Resolve the route before main.inc.php: everything except /authorize runs
// machine-to-machine (no session, no CSRF token, no login redirect).
$emmcp_route = '';
if (!empty($_SERVER['PATH_INFO'])) {
	$emmcp_route = $_SERVER['PATH_INFO'];
} elseif (!empty($_GET['route'])) {
	$emmcp_route = '/'.ltrim((string) $_GET['route'], '/');
}
$emmcp_route = rtrim($emmcp_route, '/');

if ($emmcp_route === '/authorize') {
	// The consent form grants access to the whole account: its token check
	// must not depend on a global setting an administrator can turn off.
	if (!defined('CSRFCHECK_WITH_TOKEN')) {
		define('CSRFCHECK_WITH_TOKEN', '1');
	}
}
if ($emmcp_route !== '/authorize') {
	if (!defined('NOLOGIN')) {
		define('NOLOGIN', '1');
	}
	if (!defined('NOCSRFCHECK')) {
		define('NOCSRFCHECK', '1');
	}
	if (!defined('NOTOKENRENEWAL')) {
		define('NOTOKENRENEWAL', '1');
	}
	if (!defined('NOSESSION')) {
		define('NOSESSION', '1');
	}
}
if (!defined('NOREQUIREMENU')) {
	define('NOREQUIREMENU', '1');
}
if (!defined('NOREQUIREAJAX')) {
	define('NOREQUIREAJAX', '1');
}
if (!defined('NOREQUIRESOC')) {
	define('NOREQUIRESOC', '1');
}

$res = 0;
if (!$res && file_exists("../main.inc.php")) {
	$res = @include "../main.inc.php";
}
if (!$res && file_exists("../../main.inc.php")) {
	$res = @include "../../main.inc.php";
}
if (!$res && file_exists("../../../main.inc.php")) {
	$res = @include "../../../main.inc.php";
}
if (!$res) {
	http_response_code(500);
	die('{"error":"server_error","error_description":"Main include failed"}');
}

dol_include_once('/emmcp/lib/emmcp.lib.php');
dol_include_once('/emmcp/lib/emmcp_bootstrap.php');
if (emmcp_mcp_oauth_autoload() === null) {
	http_response_code(500);
	die('{"error":"server_error","error_description":"dolibarr-mcp-oauth library not found"}');
}

dol_include_once('/emmcp/lib/emmcp_entity.lib.php');
$emmcpMulticompany = emmcpMulticompanyActive($db);
if (!$emmcpMulticompany && !isModEnabled('emmcp')) {
	emmcp_oauth_json(array('error' => 'server_error', 'error_description' => 'Module emMCP not enabled'), 503);
}
// Multicompany: OAuth requests carry no session (or the session of the
// entity the user logged into), the module only has to be enabled in one
// entity; the entity of the access is chosen at consent.
if ($emmcpMulticompany && !emmcpModuleEnabledSomewhere($db)) {
	emmcp_oauth_json(array('error' => 'server_error', 'error_description' => 'Module emMCP not enabled in any entity'), 503);
}

dol_include_once('/emmcp/class/emmcpauthlog.class.php');

// The schema must be current before anything is written to the connection
// log: on a files-only upgrade this may well be the first request served.
dol_include_once('/emmcp/class/emmcpmigrations.class.php');
EmmcpMigrations::runIfNeeded($db);

$issuer = emmcpPublicUrl('/emmcp/oauth.php');
$mcpUrl = emmcpPublicUrl('/emmcp/mcp.php');
// Metadata asked for the connector URL of one entity (mcp.php?entity=N):
// name that same URL as the protected resource.
if ($emmcpMulticompany && emmcpRequestedEntity() > 0) {
	$mcpUrl .= '?entity='.emmcpRequestedEntity();
}
$config = new \DolibarrMcpOAuth\ExposureConfig('emmcp', 'emcp_', 'EMMCP');
$oauthServer = new \DolibarrMcpOAuth\OAuthServer($db, $config);
$oauthRouter = new \DolibarrMcpOAuth\OAuthRouter($oauthServer, $config, $issuer, $mcpUrl);

/**
 * Send a JSON response and exit.
 *
 * @param array $payload  Data
 * @param int   $httpCode HTTP status
 * @return never
 */
function emmcp_oauth_json($payload, $httpCode = 200)
{
	top_httphead('application/json');
	http_response_code($httpCode);
	header('Cache-Control: no-store');
	header('Pragma: no-cache');
	header('Access-Control-Allow-Origin: *');
	print json_encode($payload, JSON_UNESCAPED_SLASHES);
	exit;
}

// CORS preflight (browser-based MCP clients hit token/register cross-origin)
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
	header('Access-Control-Allow-Origin: *');
	header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
	header('Access-Control-Allow-Headers: Content-Type, Authorization, mcp-protocol-version');
	http_response_code(204);
	exit;
}

switch ($emmcp_route) {
	// --- Discovery ---------------------------------------------------------

	case '/.well-known/oauth-authorization-server':
		emmcp_oauth_json($oauthRouter->metadataAuthorizationServer());
		// no break (emmcp_oauth_json exits)

	// A client that asks for the OpenID route validates the answer as OpenID
	// Connect discovery: it gets its own document, carrying the three fields
	// that requires. The RFC 8414 document above must stay free of them.
	case '/.well-known/openid-configuration':
		emmcp_oauth_json($oauthRouter->metadataOpenIdConfiguration());
		// no break

	case '/jwks':
		emmcp_oauth_json($oauthRouter->jwks());
		// no break (emmcp_oauth_json exits)

	case '/.well-known/oauth-protected-resource':
		emmcp_oauth_json($oauthRouter->metadataProtectedResource());
		// no break

	// --- Dynamic Client Registration (RFC 7591) -----------------------------

	case '/register':
		if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
			emmcp_oauth_json(array('error' => 'invalid_request', 'error_description' => 'POST required'), 405);
		}
		$body = json_decode((string) file_get_contents('php://input'), true);
		if (!is_array($body)) {
			emmcp_oauth_json(array('error' => 'invalid_client_metadata', 'error_description' => 'Invalid JSON body'), 400);
		}
		$r = $oauthRouter->handleRegister($body);
		if ($r['httpCode'] < 300) {
			EmmcpAuthLog::record($db, 'register', true, 'Client registered: '.($body['client_name'] ?? '?').' -> '.implode(', ', (array) ($body['redirect_uris'] ?? array())), $r['payload']['client_id'] ?? null);
		} else {
			EmmcpAuthLog::record($db, 'register', false, ($r['payload']['error'] ?? '').': '.($r['payload']['error_description'] ?? '').' (client '.($body['client_name'] ?? '?').')');
		}
		emmcp_oauth_json($r['payload'], $r['httpCode']);
		// no break

	// --- Token endpoint ------------------------------------------------------

	case '/token':
		if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
			emmcp_oauth_json(array('error' => 'invalid_request', 'error_description' => 'POST required'), 405);
		}
		$getPost = fn(string $name, $default) => GETPOST($name, 'alphanohtml') ?: $default;
		if ($emmcpMulticompany) {
			// The tokens issued here inherit the entity of the code or refresh
			// token they come from (the one chosen at consent).
			$grantEntity = 0;
			if (GETPOST('grant_type', 'alphanohtml') === 'authorization_code') {
				$grantEntity = emmcpTokenEntity($db, 'code', (string) GETPOST('code', 'alphanohtml'));
			} elseif (GETPOST('grant_type', 'alphanohtml') === 'refresh_token') {
				$grantEntity = emmcpTokenEntity($db, 'refresh', (string) GETPOST('refresh_token', 'alphanohtml'));
			}
			emmcpSwitchEntity($db, $grantEntity);
		}
		$r = $oauthRouter->handleToken($getPost, $_SERVER);
		$tokenClientId = (string) GETPOST('client_id', 'alphanohtml');
		$grantType = (string) GETPOST('grant_type', 'alphanohtml');
		if ($r['httpCode'] === 200) {
			EmmcpAuthLog::record($db, 'token', true, 'Tokens issued (grant '.$grantType.')', $tokenClientId);
		} else {
			$failure = method_exists($oauthRouter, 'lastFailure') ? $oauthRouter->lastFailure() : null;
			EmmcpAuthLog::record($db, 'token', false, 'grant '.$grantType.': '.($failure ?: ($r['payload']['error'] ?? 'error')), $tokenClientId);
		}
		emmcp_oauth_json($r['payload'], $r['httpCode']);
		// no break

	// --- Authorization endpoint (login + consent) ----------------------------

	case '/authorize':
		// From here on, $user is a logged-in Dolibarr user (main.inc.php
		// displayed the login form first if needed).

		$params = array(
			'client_id' => (string) GETPOST('client_id', 'alphanohtml'),
			'redirect_uri' => (string) GETPOST('redirect_uri', 'alphanohtml'),
			'state' => (string) GETPOST('state', 'alphanohtml'),
			'scope' => (string) GETPOST('scope', 'alphanohtml'),
			'resource' => (string) GETPOST('resource', 'alphanohtml'),
			'response_type' => (string) GETPOST('response_type', 'alphanohtml'),
			'code_challenge' => (string) GETPOST('code_challenge', 'alphanohtml'),
			'code_challenge_method' => (string) GETPOST('code_challenge_method', 'alphanohtml'),
		);

		$decision = $oauthRouter->validateAuthorizeRequest($params);

		// Never redirect to an unvalidated URI (open redirect protection)
		if (!$decision->valid && $decision->redirectUri === null) {
			// Name which of the two it is: an unknown client_id usually means
			// the registration the AI client remembers no longer exists here.
			$knownClient = $params['client_id'] !== '' ? $oauthServer->getClient($params['client_id']) : null;
			EmmcpAuthLog::record(
				$db,
				'authorize',
				false,
				$knownClient
					? 'redirect_uri not registered for this client: '.$params['redirect_uri']
					: 'unknown client_id: the AI client uses a registration this server no longer has; remove and re-add the connector',
				$params['client_id'],
				(int) $user->id
			);
			llxHeader('', 'emMCP OAuth');
			print '<div class="error">Invalid OAuth request: unknown client_id or unregistered redirect_uri.</div>';
			llxFooter();
			exit;
		}

		if (!$decision->valid) {
			EmmcpAuthLog::record($db, 'authorize', false, $decision->error.($decision->errorDescription !== null ? ': '.$decision->errorDescription : ''), $params['client_id'], (int) $user->id);
			$redirectParams = array('error' => $decision->error);
			if ($decision->errorDescription !== null) {
				$redirectParams['error_description'] = $decision->errorDescription;
			}
			$redirectParams['state'] = $decision->state;
			header('Location: '.\DolibarrMcpOAuth\Support\UrlHelper::buildRedirect($decision->redirectUri, $redirectParams + array('iss' => $oauthRouter->issuer())), true, 302);
			exit;
		}

		$client = $decision->client;
		$redirectUri = $decision->redirectUri;
		$state = $decision->state;
		$scope = $decision->scope;
		$resource = $decision->resource;
		$codeChallenge = $decision->codeChallenge;

		$action = GETPOST('action', 'aZ09');
		$langs->load('emmcp@emmcp');

		// Rights checked before anything is shown or granted: the right to use
		// emMCP at all, and, when the user has no REST API key yet, the right
		// to have one created (consent creates the key the tools act through).
		$consentRefusal = '';
		if (!$user->hasRight('emmcp', 'use')) {
			$consentRefusal = $langs->transnoentities('EmmcpOAuthNoUseRight', dol_escape_htmltag($user->login));
			EmmcpAuthLog::record($db, 'consent', false, 'User lacks the right "Use emMCP"', $client->client_id, (int) $user->id);
		} elseif (empty($user->api_key) && !$oauthServer->mayCreateApiKey((int) $user->id)) {
			$consentRefusal = $langs->transnoentities('EmmcpOAuthApiKeyNotAllowed', dol_escape_htmltag($user->login));
			EmmcpAuthLog::record($db, 'consent', false, 'apikey_not_allowed: no REST API key and no right to create one', $client->client_id, (int) $user->id);
		}
		if ($consentRefusal !== '') {
			llxHeader('', $langs->trans('EmmcpOAuthConsentTitle'));
			print '<div class="error" style="max-width: 640px; margin: 60px auto;">'.$consentRefusal.'</div>';
			llxFooter();
			exit;
		}

		// Multicompany: the entities this user may connect (access to the
		// entity + emMCP enabled there). A connector URL of one entity
		// (mcp.php?entity=N, passed back as "resource") fixes the choice.
		$consentEntities = array();
		$lockedEntity = 0;
		$defaultEntity = 0;
		if ($emmcpMulticompany) {
			$consentEntities = emmcpUserMcpEntities($db, (int) $user->id);
			$lockedEntity = emmcpRequestedEntity((string) $resource);
			$entityRefusal = '';
			if ($lockedEntity > 0 && !isset($consentEntities[$lockedEntity])) {
				$entityRefusal = $langs->transnoentities('EmmcpOAuthEntityRefused', (int) $lockedEntity, dol_escape_htmltag($user->login));
			} elseif (empty($consentEntities)) {
				$entityRefusal = $langs->transnoentities('EmmcpOAuthNoEntity', dol_escape_htmltag($user->login));
			}
			if ($entityRefusal !== '') {
				EmmcpAuthLog::record($db, 'consent', false, 'No usable entity for this user'.($lockedEntity > 0 ? ' (connector of entity '.$lockedEntity.')' : ''), $client->client_id, (int) $user->id, $lockedEntity > 0 ? $lockedEntity : null);
				llxHeader('', $langs->trans('EmmcpOAuthConsentTitle'));
				print '<div class="error" style="max-width: 640px; margin: 60px auto;">'.$entityRefusal.'</div>';
				llxFooter();
				exit;
			}
			if ($lockedEntity > 0) {
				$defaultEntity = $lockedEntity;
			} elseif (isset($consentEntities[(int) $conf->entity])) {
				$defaultEntity = (int) $conf->entity;
			} else {
				$defaultEntity = (int) array_key_first($consentEntities);
			}
		}

		if ($action === 'consent' && $_SERVER['REQUEST_METHOD'] === 'POST') {
			// CSRF is enforced by main.inc.php (token checked on POST)
			if ($emmcpMulticompany && GETPOST('decision', 'aZ09') === 'accept') {
				$chosenEntity = $lockedEntity > 0 ? $lockedEntity : GETPOSTINT('emmcp_entity');
				if (!isset($consentEntities[$chosenEntity])) {
					EmmcpAuthLog::record($db, 'consent', false, 'Entity '.$chosenEntity.' refused: no access or emMCP not enabled there', $client->client_id, (int) $user->id);
					header('Location: '.\DolibarrMcpOAuth\Support\UrlHelper::buildRedirect($redirectUri, array('error' => 'access_denied', 'error_description' => 'No access to the chosen entity', 'state' => $state, 'iss' => $oauthRouter->issuer())), true, 302);
					exit;
				}
				// The code (then the tokens) are stored in the chosen entity.
				emmcpSwitchEntity($db, $chosenEntity);
			}
			if (GETPOST('decision', 'aZ09') === 'accept') {
				// The REST API key the MCP tools act through is created here,
				// at the moment the user grants access, and never again on the
				// request path: removing it is how an administrator ends the
				// access.
				$code = ($oauthServer->ensureUserApiKey((int) $user->id) === null) ? null
					: $oauthServer->createAuthorizationCode($client, (int) $user->id, $redirectUri, $codeChallenge, $scope, $resource);
				if ($code === null) {
					EmmcpAuthLog::record($db, 'consent', false, 'server_error: '.($oauthServer->error ?: 'could not create the authorization code'), $client->client_id, (int) $user->id);
					header('Location: '.\DolibarrMcpOAuth\Support\UrlHelper::buildRedirect($redirectUri, array('error' => 'server_error', 'state' => $state, 'iss' => $oauthRouter->issuer())), true, 302);
					exit;
				}
				dol_syslog('[EMMCP] OAuth consent granted by user '.$user->login.' to client '.$client->client_id, LOG_INFO);
				EmmcpAuthLog::record($db, 'consent', true, 'Access granted by the user'.($emmcpMulticompany ? ' for entity '.((int) $conf->entity) : ''), $client->client_id, (int) $user->id);
				header('Location: '.\DolibarrMcpOAuth\Support\UrlHelper::buildRedirect($redirectUri, array('code' => $code, 'state' => $state, 'iss' => $oauthRouter->issuer())), true, 302);
				exit;
			}
			dol_syslog('[EMMCP] OAuth consent denied by user '.$user->login.' to client '.$client->client_id, LOG_INFO);
			EmmcpAuthLog::record($db, 'consent', false, 'access_denied: the user refused', $client->client_id, (int) $user->id);
			header('Location: '.\DolibarrMcpOAuth\Support\UrlHelper::buildRedirect($redirectUri, array('error' => 'access_denied', 'state' => $state, 'iss' => $oauthRouter->issuer())), true, 302);
			exit;
		}

		// Consent screen
		llxHeader('', $langs->trans('EmmcpOAuthConsentTitle'));

		// The name is chosen by whoever registered the client: cleaned again here
		// (clients registered before the rules), escaped, and never handed to
		// trans() as a parameter (its tag markers would survive the escaping).
		$clientLabel = \DolibarrMcpOAuth\OAuthServer::sanitizeClientName((string) $client->client_name);
		if ($clientLabel === '') {
			$clientLabel = (string) $client->client_id;
		}

		// This page runs with NOREQUIREMENU, and without a menu Dolibarr still
		// lays the content out in a table: #id-right stays a table-cell that
		// shrinks to its content, so the usual "margin: auto" has no width to
		// share and the card sticks to the left. Give the two wrappers a real
		// width for this page only, then centre the card inside them.
		print '<style>
#id-right { display: block !important; width: 100% !important; }
#id-right > .fiche { width: auto !important; }
.emmcp-consent { max-width: 540px; margin: 60px auto; padding: 32px 36px 28px; background: #fff;
	border: 1px solid #e3e3e3; border-radius: 10px; box-shadow: 0 2px 10px rgba(0,0,0,.07); }
.emmcp-consent h1 { margin: 0 0 22px; font-size: 1.35em; font-weight: 600; text-align: center; line-height: 1.3;
	border: 0; background: none; padding: 0; color: #1a1a1a; }
/* Dolibarr puts tabindex="-1" on the heading and focuses it on load, which
   draws a focus ring around the title. The heading is not interactive, so
   the ring carries no information here. */
.emmcp-consent h1:focus { outline: none; }
.emmcp-consent h1 .fa-lock { color: #2b7ab5 !important; margin-right: 9px; }
.emmcp-consent .emmcp-intro { margin: 0 0 6px; line-height: 1.55; }
.emmcp-consent .emmcp-redirect { margin: 12px 0 0; line-height: 1.5; }
.emmcp-consent ul { margin: 18px 0 26px; padding-left: 22px; line-height: 1.6; }
.emmcp-consent .emmcp-entity { margin: 0 0 22px; padding: 12px 14px; background: #f6f9fc; border: 1px solid #dbe6f0; border-radius: 6px; }
.emmcp-consent .emmcp-entity select { margin: 6px 0 4px; }
.emmcp-consent .emmcp-entity .emmcp-entity-name { display: inline-block; margin: 6px 0 4px; font-size: 1.05em; }
.emmcp-consent .emmcp-actions { text-align: center; margin-top: 4px; }
.emmcp-consent .emmcp-actions button { margin: 0 6px; padding: 10px 26px; font-size: 1em; font-weight: 600;
	border-radius: 5px; cursor: pointer; background-image: none; text-shadow: none; }
.emmcp-consent .emmcp-actions .emmcp-accept { background: #2b7ab5; border: 1px solid #24689b; color: #fff; }
.emmcp-consent .emmcp-actions .emmcp-accept:hover { background: #24689b; }
.emmcp-consent .emmcp-actions .emmcp-deny { background: #f2f2f2; border: 1px solid #ccc; color: #444; }
.emmcp-consent .emmcp-actions .emmcp-deny:hover { background: #e6e6e6; }
</style>';

		print '<div class="emmcp-consent">';
		print '<h1>'.img_picto('', 'lock', 'class="pictofixedwidth"').dol_escape_htmltag($langs->trans('EmmcpOAuthConsentTitle')).'</h1>';
		print '<div class="info emmcp-intro">';
		print \DolibarrMcpOAuth\Support\ConsentText::trans($langs, 'EmmcpOAuthConsentIntro', array('<strong>'.dol_escape_htmltag($clientLabel).'</strong>', '<strong>'.dol_escape_htmltag($user->login).'</strong>'));
		print '</div>';
		// Where the authorization code will go. The client name is chosen by
		// whoever registered the client; the host is not.
		$redirectInfo = $oauthServer->describeRedirect($client, $redirectUri);
		print '<div class="'.($redirectInfo['known'] ? 'opacitymedium' : 'warning').' emmcp-redirect">';
		print \DolibarrMcpOAuth\Support\ConsentText::trans($langs, 'EmmcpOAuthConsentRedirect', array('<strong>'.dol_escape_htmltag($redirectInfo['host']).'</strong>'));
		if (!$redirectInfo['known']) {
			print '<br>'.$langs->trans('EmmcpOAuthConsentUnknownHost');
		}
		if ($redirectInfo['registered_ago'] >= 0 && $redirectInfo['registered_ago'] < 86400) {
			print '<br>'.$langs->trans('EmmcpOAuthConsentRegisteredRecently', max(1, (int) round($redirectInfo['registered_ago'] / 60)));
		}
		print '</div>';
		print '<ul>';
		print '<li>'.$langs->trans('EmmcpOAuthConsentScope1').'</li>';
		print '<li>'.$langs->trans('EmmcpOAuthConsentScope2').'</li>';
		print '</ul>';

		print '<form method="POST" action="'.dol_escape_htmltag($issuer.'/authorize').'">';
		if ($emmcpMulticompany) {
			print '<div class="emmcp-entity">';
			print '<label for="emmcp_entity"><strong>'.$langs->trans('EmmcpOAuthConsentEntity').'</strong></label><br>';
			if ($lockedEntity > 0 || count($consentEntities) === 1) {
				print '<span class="emmcp-entity-name">'.dol_escape_htmltag($consentEntities[$defaultEntity]['label']).' <span class="opacitymedium">(#'.$defaultEntity.')</span></span>';
				print '<input type="hidden" name="emmcp_entity" value="'.$defaultEntity.'">';
			} else {
				print '<select id="emmcp_entity" name="emmcp_entity" class="minwidth300">';
				foreach ($consentEntities as $id => $entityRow) {
					print '<option value="'.((int) $id).'"'.($id === $defaultEntity ? ' selected' : '').'>'.dol_escape_htmltag($entityRow['label']).' (#'.((int) $id).')</option>';
				}
				print '</select>';
			}
			print '<div class="opacitymedium small">'.$langs->trans('EmmcpOAuthConsentEntityHelp').'</div>';
			print '</div>';
		}
		print '<input type="hidden" name="token" value="'.newToken().'">';
		print '<input type="hidden" name="action" value="consent">';
		foreach ($params as $k => $v) {
			print '<input type="hidden" name="'.$k.'" value="'.dol_escape_htmltag($v).'">';
		}
		print '<div class="emmcp-actions">';
		print '<button type="submit" name="decision" value="accept" class="button emmcp-accept">'.$langs->trans('EmmcpOAuthAccept').'</button>';
		print '<button type="submit" name="decision" value="deny" class="button emmcp-deny">'.$langs->trans('EmmcpOAuthDeny').'</button>';
		print '</div>';
		print '</form>';
		print '</div>';

		llxFooter();
		exit;
		// no break

	default:
		emmcp_oauth_json(array('error' => 'invalid_request', 'error_description' => 'Unknown route: '.$emmcp_route), 404);
}
