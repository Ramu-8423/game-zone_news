
<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Api\AviatorApiController;
use App\Http\Controllers\Api\ChikangameController;


// IP	145.223.17.195
// Port	65002
// Username	u921379270

Route::post('/register',[UserController::class,'register']);
Route::post('/login',[UserController::class,'login']);
Route::get('/profile/{id}', [UserController::class, 'profile']);
Route::get('/wallet/{id}', [UserController::class, 'wallet']);
Route::post('/updateprofile', [UserController::class, 'updateprofile']);
Route::get('/allimage', [UserController::class, 'allimage']);
Route::post('/editpassword', [UserController::class, 'editpassword']);
Route::get('/notification', [UserController::class, 'notification']);
Route::get('/aboutus/{type}', [UserController::class, 'about_us']);
Route::post('/giftcards', [UserController::class, 'giftcards']);
Route::get('/Gifthistory/{userid}', [UserController::class, 'Gifthistory']);
Route::post('/feedback', [UserController::class, 'feedback']);
Route::get('/wallettransfer/{userid}', [UserController::class, 'wallettransfer']);
Route::get('/bankname', [UserController::class, 'bankname']);
Route::post('/addbank', [UserController::class, 'addbank']);
Route::get('/viewbank/{userid}', [UserController::class, 'viewbank']);
Route::get('/getPaymentLimits', [UserController::class, 'getPaymentLimits']);
Route::post('/withdrawal', [UserController::class, 'withdrawal']);
Route::post('/withdrawalhistory', [UserController::class, 'withdrawalhistory']);
Route::post('/payinghistory', [UserController::class, 'payinghistory']);
Route::get('/TransactionType', [UserController::class, 'TransactionType']);
Route::post('/Transaction_wallet_histories', [UserController::class, 'walletHistories']);
Route::get('/customer_service', [UserController::class, 'customer_service']);
Route::get('/live_notification', [UserController::class, 'notifications']);
Route::get('/banner', [UserController::class, 'banner']);







     Route::controller(AviatorApiController::class)->group(function () {
     Route::post('/aviator_bet','aviatorBet');
     Route::post('/aviator_cashout','aviator_cashout');
     Route::post('/aviator_history','aviator_history');
     Route::get('/aviator_last_five_result','last_five_result');
     Route::get('/aviator_bet_cancel','bet_cancel');
     Route::post('/result_insert_new','result_insert_new');
     Route::get('/result_half_new','result_half_new');
});


   Route::controller(ChikangameController::class)->group(function () {
    Route::any('/bet', 'bet');                 // POST /bet
    Route::get('/bet_values', 'bet_values');     // GET /bet/values
    Route::get('/history', 'betHistory');    // GET /bet/history
    Route::post('/cashout', 'cashout');      // POST /bet/cashout
    Route::get('/multiplier', 'multiplier');           // GET /multiplier
    Route::get('/getGameRules', 'getGameRules'); // GET /multiplier/getGameRules
});









