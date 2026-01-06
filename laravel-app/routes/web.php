<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\RagChatController;
use App\Http\Controllers\RagAdminController;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "web" middleware group. Make something great!
|
*/

Route::get('/', function () {
    return view('welcome');
});

Route::get('/konsultasi/kirim', fn() => view('embed.kirim'))->name('embed.kirim');
Route::get('/tentang-kami', fn() => view('embed.tentang'))->name('embed.tentang');
Route::get('/kontak', fn() => view('embed.kontak'))->name('embed.kontak');

Route::get('/chat', [RagChatController::class, 'index'])->name('chat.index');
Route::post('/chat/ask', [RagChatController::class, 'ask'])->name('chat.ask');

Route::get('/admin', [RagAdminController::class, 'showImport'])->name('rag.admin.import.show');
Route::post('/rag/admin/import/preview', [RagAdminController::class, 'preview'])->name('rag.admin.import.preview');
Route::post('/rag/admin/import/start', [RagAdminController::class, 'startImport'])->name('rag.admin.import.start');
Route::get('/rag/admin/import/status/{id}', [RagAdminController::class, 'status'])->name('rag.admin.import.status');
Route::post('/rag/admin/import/cancel', [RagAdminController::class, 'cancel'])->name('rag.admin.import.cancel');


Route::get('/rag/template/excel', [RagAdminController::class, 'downloadTemplate'])->name('rag.admin.template');
