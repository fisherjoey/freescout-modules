<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

Route::group(['middleware' => ['web', 'auth'], 'prefix' => \Helper::getSubdirectory(), 'namespace' => 'Modules\Mentions\Http\Controllers'], function () {
    Route::get('/mentions/users', 'MentionsController@users')->name('mentions.users');
});
