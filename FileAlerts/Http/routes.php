<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

// Every action also checks for an admin in the controller. POST routes get
// core's CSRF check from the "web" middleware group.
Route::group(['middleware' => ['web', 'auth'], 'prefix' => \Helper::getSubdirectory(), 'namespace' => 'Modules\FileAlerts\Http\Controllers'], function () {
    Route::get('/file-alerts', 'AlertsController@index')->name('filealerts.settings');
    Route::post('/file-alerts', 'AlertsController@save')->name('filealerts.save');
    Route::post('/file-alerts/test', 'AlertsController@test')->name('filealerts.test');
});
