<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

Route::group(['middleware' => ['web', 'auth'], 'prefix' => \Helper::getSubdirectory(), 'namespace' => 'Modules\ClientFiles\Http\Controllers'], function () {
    Route::get('/client-files', 'ClientFilesController@board')->name('clientfiles.board');
    Route::get('/client-files/stages', 'ClientFilesController@stages')->name('clientfiles.stages');
    Route::post('/client-files/stages', 'ClientFilesController@saveStages')->name('clientfiles.stages.save');
    Route::get('/client-files/checklist', 'ClientFilesController@checklistDefaults')->name('clientfiles.checklist');
    Route::post('/client-files/checklist', 'ClientFilesController@saveChecklistDefaults')->name('clientfiles.checklist.save');
    Route::post('/client-files/checklist/templates', 'ClientFilesController@templateCreate')->name('clientfiles.templates.create');
    Route::post('/client-files/checklist/templates/{id}/delete', 'ClientFilesController@templateDelete')->where('id', '[0-9]+')->name('clientfiles.templates.delete');
    Route::post('/client-files/{id}/return-type', 'ClientFilesController@returnType')->where('id', '[0-9]+');
    Route::post('/client-files/{id}/stage', 'ClientFilesController@setStage')->where('id', '[0-9]+');
    Route::post('/client-files/{id}/take', 'ClientFilesController@take')->where('id', '[0-9]+');
    Route::post('/client-files/{id}/release', 'ClientFilesController@release')->where('id', '[0-9]+');
    Route::post('/client-files/away', 'ClientFilesController@awaySet')->name('clientfiles.away.set');
    Route::post('/client-files/away/{id}/clear', 'ClientFilesController@awayClear')->where('id', '[0-9]+')->name('clientfiles.away.clear');
    Route::post('/client-files/{id}/due', 'ClientFilesController@dueDate')->where('id', '[0-9]+');
    Route::post('/client-files/settings/due', 'ClientFilesController@saveDueDefault')->name('clientfiles.settings.due');
    Route::post('/client-files/{id}/rename', 'ClientFilesController@rename')->where('id', '[0-9]+');
    Route::post('/client-files/{id}/items', 'ClientFilesController@addItem')->where('id', '[0-9]+');
    Route::post('/client-files/{id}/items/{item}/status', 'ClientFilesController@itemStatus')->where(['id' => '[0-9]+', 'item' => '[0-9]+']);
    Route::post('/client-files/{id}/items/{item}/remove', 'ClientFilesController@removeItem')->where(['id' => '[0-9]+', 'item' => '[0-9]+']);
    Route::post('/client-files/{id}/waiting', 'ClientFilesController@waiting')->where('id', '[0-9]+');
    Route::post('/client-files/{id}/reminder', 'ClientFilesController@reminder')->where('id', '[0-9]+');
    Route::post('/client-files/conversation/{conv}/move', 'ClientFilesController@moveConversation')->where('conv', '[0-9]+');
    Route::get('/client-files/households/search', 'ClientFilesController@householdSearch')->name('clientfiles.households.search');
    Route::post('/client-files/households', 'ClientFilesController@householdCreate');
    Route::post('/client-files/households/{id}/members', 'ClientFilesController@householdAdd')->where('id', '[0-9]+');
    Route::post('/client-files/households/{id}/members/{customer}/remove', 'ClientFilesController@householdRemove')->where(['id' => '[0-9]+', 'customer' => '[0-9]+']);
    Route::post('/client-files/households/{id}/rename', 'ClientFilesController@householdRename')->where('id', '[0-9]+');
    Route::post('/client-files/households/{id}/delete', 'ClientFilesController@householdDelete')->where('id', '[0-9]+');
});
