<?php

use Illuminate\Support\Facades\Route;

Route::view('/', 'site.home')->name('home');
Route::view('/chess', 'site.chess', ['title' => 'Chess'])->name('chess');
Route::view('/cribbage', 'site.cribbage', ['title' => 'Cribbage'])->name('cribbage');
Route::view('/privacy', 'site.privacy', ['title' => 'Privacy Policy'])->name('privacy');
Route::view('/terms', 'site.terms', ['title' => 'Terms of Use'])->name('terms');
Route::view('/support', 'site.support', ['title' => 'Support'])->name('support');
