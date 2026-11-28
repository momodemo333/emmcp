<?php
/* Copyright (C) 2026 Morgan Demoulin <support@e-dem.com>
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
 * \file    tests/rest_probe_test.php
 * \ingroup emmcp
 * \brief   Verdict of the Diagnostic REST API self-test (emmcpClassifyRestProbe).
 *
 * Pure function, no Dolibarr needed: php tests/rest_probe_test.php
 */

require_once __DIR__.'/../lib/emmcp.lib.php';

$failures = 0;
function check($label, $ok)
{
	global $failures;
	print ($ok ? '  OK   ' : '  FAIL ').$label."\n";
	$failures += $ok ? 0 : 1;
}

check('fast 200 is ok', emmcpClassifyRestProbe(200, 120, '') === 'ok');
check('200 in 4.9 s is still ok', emmcpClassifyRestProbe(200, 4999, '') === 'ok');
check('200 in 5 s or more is slow', emmcpClassifyRestProbe(200, 5000, '') === 'slow' && emmcpClassifyRestProbe(200, 29000, '') === 'slow');
check('curl 28 is a timeout', emmcpClassifyRestProbe(0, 35000, 'Operation timed out after 35001 milliseconds with 0 bytes received') === 'timeout');
check('401 / 403 / 503 are errors', emmcpClassifyRestProbe(401, 80, '') === 'error' && emmcpClassifyRestProbe(403, 80, '') === 'error' && emmcpClassifyRestProbe(503, 80, '') === 'error');
check('connection refused is an error', emmcpClassifyRestProbe(0, 3, 'Failed to connect to host port 443: Connection refused') === 'error');

print $failures === 0 ? "PASSED\n" : $failures." FAILURE(S)\n";
exit($failures === 0 ? 0 : 1);
