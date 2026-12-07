<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

// URLs live under /sr/ and route names under sr_replies. so they cannot clash
// with FreeScout's official Saved Replies module.
Route::group(['middleware' => ['web', 'auth'], 'prefix' => \Helper::getSubdirectory(), 'namespace' => 'Modules\SavedReplies\Http\Controllers'], function () {
    Route::get('/sr/saved-replies', 'SavedRepliesController@index')->name('sr_replies.index');
    Route::get('/sr/saved-replies/create', 'SavedRepliesController@create')->name('sr_replies.create');
    Route::post('/sr/saved-replies', 'SavedRepliesController@store')->name('sr_replies.store');
    Route::get('/sr/saved-replies/picker', 'SavedRepliesController@picker')->name('sr_replies.picker');
    Route::get('/sr/saved-replies/{id}/edit', 'SavedRepliesController@edit')->where('id', '[0-9]+')->name('sr_replies.edit');
    Route::post('/sr/saved-replies/{id}', 'SavedRepliesController@update')->where('id', '[0-9]+')->name('sr_replies.update');
    Route::post('/sr/saved-replies/{id}/delete', 'SavedRepliesController@destroy')->where('id', '[0-9]+')->name('sr_replies.delete');
    Route::get('/sr/saved-replies/{id}/render', 'SavedRepliesController@render')->where('id', '[0-9]+')->name('sr_replies.render');
});
