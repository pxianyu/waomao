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

use Webman\Route;

Route::get('/health', static function () {
    return json([
        'code' => 0,
        'msg' => 'ok',
        'data' => ['service' => 'waimao-backend'],
    ]);
});

Route::disableDefaultRoute();
Route::disableDefaultRoute('admin');

require app_path('platform/route.php');
require app_path('merchant/route.php');
require app_path('dealer/route.php');
