<?php

use App\Http\Controllers\Api\V1\MediaUploadController;
use Illuminate\Support\Facades\Route;

Route::post('/v1/media/upload', [MediaUploadController::class, 'store'])->middleware('throttle:20,1');
