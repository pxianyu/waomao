<?php
/**
 * This file is part of webman.
 *
 * Licensed under The MIT License
 * For full copyright and license information, please see the MIT-LICENSE.txt
 * Redistributions of files must retain the above copyright notice.
 *
 * @author    walkor<walkor@workerman.net>
 * @copyright walkor<walkor@workerman.net>
 * @link      http://www.workerman.net/
 * @license   http://www.opensource.org/licenses/mit-license.php MIT License
 */

use support\Log;
use support\Request;
use app\process\Http;

global $argv;
$isTesting = getenv('APP_ENV') === 'testing';
$configuredPort = $isTesting
    ? (string)(getenv('TEST_HTTP_PORT') ?: '18787')
    : (string)(getenv('app_port') ?: (getenv('APP_PORT') ?: '8781'));
$defaultPort = $isTesting ? 18787 : 8781;
$listenPort = ctype_digit($configuredPort) ? (int)$configuredPort : $defaultPort;
if ($listenPort < 1 || $listenPort > 65535) {
    $listenPort = $defaultPort;
}

return [
    'webman' => [
        'handler' => Http::class,
        'listen' => 'http://0.0.0.0:' . $listenPort,
        'count' => $isTesting ? 1 : cpu_count() * 4,
        'user' => '',
        'group' => '',
        'reusePort' => false,
        'eventLoop' => '',
        'context' => [],
        'constructor' => [
            'requestClass' => Request::class,
            'logger' => Log::channel('default'),
            'appPath' => app_path(),
            'publicPath' => public_path()
        ]
    ],
    // File update detection and automatic reload
    'monitor' => [
        'handler' => app\process\Monitor::class,
        'reloadable' => false,
        'constructor' => [
            // Monitor these directories
            'monitorDir' => array_merge([
                app_path(),
                config_path(),
                base_path() . '/process',
                base_path() . '/support',
                base_path() . '/resource',
                base_path() . '/.env',
            ], glob(base_path() . '/plugin/*/app'), glob(base_path() . '/plugin/*/config'), glob(base_path() . '/plugin/*/api')),
            // Files with these suffixes will be monitored
            'monitorExtensions' => [
                'php', 'html', 'htm', 'env'
            ],
            'options' => [
                // Keep the same Worker alive across requests during verification.
                'enable_file_monitor' => !$isTesting && !in_array('-d', $argv) && DIRECTORY_SEPARATOR === '/',
                'enable_memory_monitor' => DIRECTORY_SEPARATOR === '/',
            ]
        ]
    ]
];
