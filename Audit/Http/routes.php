<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

// Every action also checks for an admin in the controller.
Route::group(['middleware' => ['web', 'auth'], 'prefix' => \Helper::getSubdirectory(), 'namespace' => 'Modules\Audit\Http\Controllers'], function () {
    Route::get('/audit/log', 'AuditController@log')->name('audit.log');
    Route::get('/audit/log/csv', 'AuditController@logCsv')->name('audit.log.csv');
    Route::post('/audit/log/settings', 'AuditController@saveLogSettings')->name('audit.log.settings');

    Route::get('/audit/retention', 'RetentionController@index')->name('audit.retention');
    Route::get('/audit/retention/csv', 'RetentionController@csv')->name('audit.retention.csv');
    Route::post('/audit/retention/settings', 'RetentionController@saveSettings')->name('audit.retention.settings');
    Route::post('/audit/retention/purge', 'RetentionController@purge')->name('audit.retention.purge');
});
