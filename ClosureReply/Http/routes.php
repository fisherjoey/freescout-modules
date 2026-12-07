<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

Route::group(['middleware' => ['web', 'auth'], 'prefix' => \Helper::getSubdirectory(), 'namespace' => 'Modules\ClosureReply\Http\Controllers'], function () {
    Route::get('/mailbox/{id}/closure-reply', 'ClosureReplyController@settings')->where('id', '[0-9]+')->name('closurereply.settings');
    Route::post('/mailbox/{id}/closure-reply', 'ClosureReplyController@save')->where('id', '[0-9]+')->name('closurereply.save');
    Route::post('/mailbox/{id}/closure-reply/preview', 'ClosureReplyController@preview')->where('id', '[0-9]+')->name('closurereply.preview');
});
