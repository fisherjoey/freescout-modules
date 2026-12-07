<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

Route::group(['middleware' => ['web', 'auth'], 'prefix' => \Helper::getSubdirectory(), 'namespace' => 'Modules\Tags\Http\Controllers'], function () {
    Route::get('/tags', 'TagsController@manage')->name('tags.manage');
    Route::get('/tags/suggest', 'TagsController@suggest')->name('tags.suggest');
    Route::post('/tags/conversation/{conv}/add', 'TagsController@add')->where('conv', '[0-9]+')->name('tags.add');
    Route::post('/tags/conversation/{conv}/remove', 'TagsController@remove')->where('conv', '[0-9]+')->name('tags.remove');
    Route::post('/tags/{id}/update', 'TagsController@update')->where('id', '[0-9]+')->name('tags.update');
    Route::post('/tags/{id}/merge', 'TagsController@merge')->where('id', '[0-9]+')->name('tags.merge');
    Route::post('/tags/{id}/delete', 'TagsController@delete')->where('id', '[0-9]+')->name('tags.delete');
});
