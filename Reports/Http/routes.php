<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

Route::group(['middleware' => ['web', 'auth'], 'prefix' => \Helper::getSubdirectory(), 'namespace' => 'Modules\Reports\Http\Controllers'], function () {
    Route::get('/reports', 'ReportsController@index')->name('reports.index');
    Route::get('/reports/{report}', 'ReportsController@show')
        ->where('report', 'volume|response|workload|customers|clientfiles|stages|capacity|duedates')->name('reports.show');
    Route::get('/reports/{report}/csv', 'ReportsController@csv')
        ->where('report', 'volume|response|workload|customers|clientfiles|stages|capacity|duedates')->name('reports.csv');
});
