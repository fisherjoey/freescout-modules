<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

Route::group(['middleware' => ['web', 'auth'], 'prefix' => \Helper::getSubdirectory(), 'namespace' => 'Modules\TicketNumber\Http\Controllers'], function () {
    Route::get('/mailbox/{id}/ticket-numbers', 'TicketNumberController@settings')->where('id', '[0-9]+')->name('ticketnumber.settings');
    Route::post('/mailbox/{id}/ticket-numbers', 'TicketNumberController@save')->where('id', '[0-9]+')->name('ticketnumber.save');
});
