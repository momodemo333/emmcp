<?php
/**
 * Version-check URL of the descriptor (E-dem telemetry protocol v1).
 *
 * Standalone script: Dolibarr is stubbed (no database, no network).
 * Run: php tests/version_check_url_test.php
 */

declare(strict_types=1);

// Stub DolibarrModules so the descriptor can be loaded without Dolibarr.
$stubRoot = sys_get_temp_dir().'/edem-telemetry-stub-'.getmypid();
@mkdir($stubRoot.'/core/modules', 0700, true);
file_put_contents($stubRoot.'/core/modules/DolibarrModules.class.php', "<?php\nif (!class_exists('DolibarrModules')) { class DolibarrModules { public \$version; public \$url_last_version; } }\n");
define('DOL_DOCUMENT_ROOT', $stubRoot);
define('DOL_DATA_ROOT', '/srv/secret-client-path/documents');
define('DOL_MAIN_URL_ROOT', 'https://erp.Secret-Client.example/dolibarr');
define('DOL_VERSION', '21.0.4');

require_once __DIR__.'/../core/modules/modEmmcp.class.php';

$GLOBALS['conf'] = (object) array('file' => (object) array('instance_unique_id' => 'a1b2c3d4e5f6-secret'));
$GLOBALS['dolibarr_main_prod'] = 1;

$failures = 0;
function check(bool $cond, string $label): void
{
    global $failures;
    echo ($cond ? '  OK    ' : '  FAIL  ').$label."\n";
    if (!$cond) {
        $failures++;
    }
}

function versionCheckUrl(): array
{
    $rc = new ReflectionClass('modEmmcp');
    $mod = $rc->newInstanceWithoutConstructor();
    $mod->version = '9.8.7';
    $m = $rc->getMethod('edemVersionCheckUrl');
    $m->setAccessible(true);
    $url = $m->invoke($mod, 'https://www.e-dem.com/dolibarr/emmcp/last_version.php');
    $q = array();
    parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
    return array($url, $q);
}

echo "=== with instance_unique_id ===\n";
list($url, $q) = versionCheckUrl();
check(strpos($url, 'https://www.e-dem.com/dolibarr/emmcp/last_version.php?') === 0, 'same version file, parameters appended');
foreach (array('t', 'v', 'dv', 'php', 'iid', 'hid', 'src', 'env') as $k) {
    check(isset($q[$k]) && $q[$k] !== '', "parameter $k present");
}
check($q['t'] === '1' && $q['v'] === '9.8.7' && $q['dv'] === '21.0.4', 'protocol, module and Dolibarr versions');
check($q['php'] === PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION, 'PHP major.minor only');
check((bool) preg_match('/^[0-9a-f]{32}$/', $q['iid']) && (bool) preg_match('/^[0-9a-f]{32}$/', $q['hid']), 'iid and hid are 32 hex');
check($q['iid'] !== $q['hid'], 'hid differs from iid (host mixed in)');
check($q['src'] === 'u' && $q['env'] === 'prod', 'src=u, env=prod');
$lower = strtolower(urldecode($url));
check(strpos($lower, 'secret-client') === false && strpos($lower, 'a1b2c3d4e5f6') === false, 'no host and no secret in clear');
check(strpos($lower, '/srv/') === false && strpos($lower, 'edem-telemetry-stub') === false, 'no path in clear');
$iidWithId = $q['iid'];

echo "\n=== old installation without instance_unique_id ===\n";
$GLOBALS['conf']->file->instance_unique_id = '';
$GLOBALS['dolibarr_main_prod'] = 0;
list($url, $q) = versionCheckUrl();
check($q['src'] === 'p' && $q['env'] === 'dev', 'falls back on paths: src=p, env=dev');
check((bool) preg_match('/^[0-9a-f]{32}$/', $q['iid']) && $q['iid'] !== $iidWithId, 'iid still 32 hex, from another secret');
check(strpos(strtolower(urldecode($url)), '/srv/') === false, 'paths never sent in clear');
list(, $q2) = versionCheckUrl();
check($q2['iid'] === $q['iid'] && $q2['hid'] === $q['hid'], 'stable between calls');

echo "\n=== descriptor wiring ===\n";
$src = (string) file_get_contents(__DIR__.'/../core/modules/modEmmcp.class.php');
check(strpos($src, "\$this->url_last_version = \$this->edemVersionCheckUrl('https://www.e-dem.com/dolibarr/emmcp/last_version.php');") !== false, 'constructor builds url_last_version through edemVersionCheckUrl()');

@unlink($stubRoot.'/core/modules/DolibarrModules.class.php');
@rmdir($stubRoot.'/core/modules');
@rmdir($stubRoot.'/core');
@rmdir($stubRoot);

echo "\n".($failures === 0 ? "ALL TESTS PASSED\n" : "$failures FAILURE(S)\n");
exit($failures === 0 ? 0 : 1);
