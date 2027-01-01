<?php

use App\Http\Controllers\Green\AllNetController;
use App\Http\Controllers\Green\GameProtocolController;
use App\Http\Controllers\Green\VsInterfaceController;
use App\Http\Controllers\WaddamburoController;
use App\Http\Controllers\WaddamburoDanController;
use App\Http\Controllers\WaddamburoDonController;
use App\Http\Controllers\WaddamburoEventController;
use App\Http\Controllers\WaddamburoNoticeController;
use App\Http\Controllers\WaddamburoRoomController;
use App\Http\Controllers\WaddamburoScoreController;
use App\Http\Controllers\WaddamburoShopController;
use App\Http\Controllers\WaddamburoStatusController;
use App\Http\Controllers\ZucchiniCardController;
use App\Http\Controllers\ZucchiniExtraBestController;
use App\Http\Controllers\ZucchiniPairingController;
use App\Http\Middleware\LogGreenCabinetTraffic;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;

$protocolVersionPattern = 'v[0-9]{2}r[0-9]{2}(?:_[a-z]{2})?';

Route::post('api/zucchini/cards', ZucchiniCardController::class)
    ->middleware(['zucchini.token', 'throttle:zucchini-cards']);

Route::post('api/zucchini/extra/bests', ZucchiniExtraBestController::class)
    ->middleware(['zucchini.token', 'throttle:zucchini-extra']);

Route::post('api/zucchini/pairing', ZucchiniPairingController::class)
    ->middleware(['zucchini.token', 'throttle:zucchini-pairing']);

// A Waddamburo cabinet's 6-pin pairing: the same codes as Zucchini's (the site's Play page claims either).
Route::post('api/wdb/cabinet/pairing', ZucchiniPairingController::class)
    ->middleware(['wdb.cabinet', 'throttle:zucchini-pairing']);

Route::post('api/wdb/login', [WaddamburoController::class, 'login'])->middleware('throttle:wdb-login');
Route::post('api/wdb/device', [WaddamburoController::class, 'startDevice'])->middleware('throttle:wdb-login');
Route::post('api/wdb/device/token', [WaddamburoController::class, 'pollDevice'])->middleware('throttle:wdb-device-poll');
Route::get('api/wdb/realtime', [WaddamburoNoticeController::class, 'realtime'])->middleware('throttle:wdb');
Route::get('api/wdb/notices', [WaddamburoNoticeController::class, 'notices'])->middleware('throttle:wdb');
Route::get('api/wdb/dan', [WaddamburoDanController::class, 'catalogue'])->middleware('throttle:wdb');
Route::get('api/wdb/ranked-charts', [WaddamburoController::class, 'rankedCharts'])->middleware('throttle:wdb');
Route::get('api/wdb/ai/challenge', [WaddamburoController::class, 'aiChallenge'])->middleware('throttle:wdb');
Route::get('api/wdb/event', [WaddamburoEventController::class, 'current'])->middleware('throttle:wdb');
Route::middleware(['wdb.auth', 'throttle:wdb'])->prefix('api/wdb')->group(function (): void {
    Route::delete('login', [WaddamburoController::class, 'logout']);
    Route::get('charts/{sha256}/scores', [WaddamburoScoreController::class, 'scores']);
    Route::get('charts/{sha256}/scores/mine', [WaddamburoScoreController::class, 'mine']);
    Route::get('plays/{id}/replay', [WaddamburoScoreController::class, 'replay']);
    Route::post('plays/{id}/report', [WaddamburoScoreController::class, 'report'])->middleware('throttle:play-reports');
    Route::get('notifications', [WaddamburoNoticeController::class, 'notifications']);
    Route::post('notifications/read', [WaddamburoNoticeController::class, 'read']);
    // Private channel subscriptions (Pusher auth) for Waddamburo tokens.
    Route::match(['get', 'post'], 'broadcasting/auth', fn (Request $request) => Broadcast::auth($request));
    Route::get('me', [WaddamburoController::class, 'me']);
    Route::put('status', [WaddamburoStatusController::class, 'update']);
    Route::delete('status', [WaddamburoStatusController::class, 'destroy']);
    Route::get('rooms', [WaddamburoRoomController::class, 'index']);
    Route::post('rooms', [WaddamburoRoomController::class, 'store'])->middleware('throttle:wdb-rooms');
    Route::post('rooms/quick-play', [WaddamburoRoomController::class, 'quickPlay'])->middleware('throttle:wdb-rooms');
    Route::post('rooms/{code}/keep-alive', [WaddamburoRoomController::class, 'keepAlive']);
    Route::patch('rooms/{code}', [WaddamburoRoomController::class, 'update']);
    Route::post('rooms/{code}/join', [WaddamburoRoomController::class, 'join'])->middleware('throttle:wdb-rooms');
    Route::delete('rooms/{code}', [WaddamburoRoomController::class, 'destroy']);
    Route::get('rooms/{code}/ice-servers', [WaddamburoRoomController::class, 'iceServers'])->middleware('throttle:wdb-rooms');
    Route::post('cards', [WaddamburoController::class, 'card']);
    Route::get('cards/mifare-key', [WaddamburoController::class, 'mifareKey']);
    Route::post('cards/mifare', [WaddamburoController::class, 'mifareCard']);
    Route::post('pairing', [WaddamburoController::class, 'homePairing']);
    Route::post('ai/battles', [WaddamburoController::class, 'beginAiBattle'])->middleware('wdb.rules');
    Route::post('plays', [WaddamburoController::class, 'storePlays'])->middleware('wdb.rules');
    Route::post('plays/arcade-scores', [WaddamburoController::class, 'storeArcadeScores'])->middleware('wdb.rules');
    Route::post('medals/songs', [WaddamburoController::class, 'storeMedalSongs'])->middleware('wdb.rules');
    Route::post('medals/credit-end', [WaddamburoController::class, 'endCredit'])->middleware('wdb.rules');
    Route::get('shop', [WaddamburoShopController::class, 'show']);
    Route::post('shop/purchase', [WaddamburoShopController::class, 'purchase'])->middleware('wdb.rules');
    Route::post('rewards/seen', [WaddamburoShopController::class, 'rewardsSeen']);
    Route::put('rewards/nijiiro', [WaddamburoShopController::class, 'nijiiroRewards']);
    Route::post('rewards/nijiiro/song', [WaddamburoShopController::class, 'nijiiroSong'])->middleware('wdb.rules');
    // The Don-chan room (the game's pause menu): costume editor, Katsu shop, title gacha and builder, event exchange.
    Route::get('don', [WaddamburoDonController::class, 'show']);
    Route::put('don', [WaddamburoDonController::class, 'update']);
    Route::post('don/avatar', [WaddamburoDonController::class, 'saveAvatar']);
    Route::get('katsu-shop', [WaddamburoDonController::class, 'katsuShop']);
    Route::post('katsu-shop/purchase', [WaddamburoDonController::class, 'buyKatsu']);
    Route::get('gacha', [WaddamburoDonController::class, 'gacha']);
    Route::post('gacha/pull', [WaddamburoDonController::class, 'pull']);
    Route::put('title', [WaddamburoDonController::class, 'title']);
    Route::get('event/shop', [WaddamburoDonController::class, 'eventShop']);
    Route::post('event/purchase', [WaddamburoDonController::class, 'buyEvent']);
    Route::post('dan/plays', [WaddamburoDanController::class, 'storePlays'])->middleware('wdb.rules');
    Route::post('rankings', [WaddamburoController::class, 'rankings']);
    Route::get('bests', [WaddamburoController::class, 'bests']);
    Route::put('charts/{sha256}', [WaddamburoController::class, 'storeChart'])->middleware('wdb.rules');
});

Route::middleware(LogGreenCabinetTraffic::class)->group(function () use ($protocolVersionPattern): void {
    Route::post('sys/servlet/PowerOn', [AllNetController::class, 'powerOn']);
    Route::post('mucha_front/boardauth.do', [AllNetController::class, 'boardAuth']);
    Route::post('mucha_front/regiauth.do', [AllNetController::class, 'regiAuth']);
    Route::post('mucha_front/tokenstate.do', [AllNetController::class, 'tokenState']);
    Route::post('mucha_front/updatacheck.do', [AllNetController::class, 'updateCheck']);
    Route::post('mucha_front/downloadstate.do', [AllNetController::class, 'muchaDownloadState']);
    Route::post('mucha_front/downloaderror.do', [AllNetController::class, 'muchaDownloadError']);
    Route::match(['get', 'head'], 'updUrl1/{file?}', [AllNetController::class, 'muchaChunkImage'])->where('file', '.*');
    Route::match(['get', 'head'], 'checkUrl/{file?}', [AllNetController::class, 'muchaChunkImage'])->where('file', '.*');
    Route::post('muchja_activation/signature', [AllNetController::class, 'activationSignature']);
    Route::post('mucha_activation/otk', [AllNetController::class, 'activationOtk']);
    Route::post('v1/s12-jp-dev/garm.SystemBoard/RegisterSystemBoard', [AllNetController::class, 'garm']);
    Route::post('v1/s12-jp-dev/garm.SystemBoard/RegisterSystemBoardBilling', [AllNetController::class, 'garm']);
    Route::post('v1/s12-jp-dev/garm.Monitoring/Ping', [AllNetController::class, 'garm']);
    Route::post('/', [GameProtocolController::class, 'rootSetup']);

    Route::post('{version}/chassis/startupauth.php', [VsInterfaceController::class, 'startupAuth'])->where('version', $protocolVersionPattern);
    Route::post('{version}/chassis/verupauth.php', [VsInterfaceController::class, 'verupAuth'])->where('version', $protocolVersionPattern);
    Route::post('{version}/chassis/verupcomplete.php', [VsInterfaceController::class, 'verupComplete'])->where('version', $protocolVersionPattern);
    Route::post('{version}/chassis/heartbeat.php', [GameProtocolController::class, 'heartbeat'])->where('version', $protocolVersionPattern);
    Route::post('{version}/chassis/initialdatacheck.php', [GameProtocolController::class, 'initialDataCheck'])->where('version', $protocolVersionPattern);
    Route::post('{version}/chassis/bookkeeping.php', [GameProtocolController::class, 'bookKeeping'])->where('version', $protocolVersionPattern);
    Route::post('{version}/chassis/coinsetting.php', [GameProtocolController::class, 'coinSetting'])->where('version', $protocolVersionPattern);
    Route::post('{version}/chassis/baidcheck.php', [GameProtocolController::class, 'baid'])->where('version', $protocolVersionPattern);
    Route::post('{version}/chassis/mydonentry.php', [GameProtocolController::class, 'mydonEntry'])->where('version', $protocolVersionPattern);
    Route::post('{version}/chassis/userdata.php', [GameProtocolController::class, 'userData'])->where('version', $protocolVersionPattern);
    Route::post('{version}/chassis/playresult.php', [GameProtocolController::class, 'playResult'])->where('version', $protocolVersionPattern);
    Route::post('{version}/chassis/songinfo.php', [GameProtocolController::class, 'songInfo'])->where('version', $protocolVersionPattern);
    Route::post('{version}/chassis/selfbest.php', [GameProtocolController::class, 'selfBest'])->where('version', $protocolVersionPattern);
    Route::post('{version}/chassis/mainichisong.php', [GameProtocolController::class, 'mainichiSong'])->where('version', $protocolVersionPattern);
    Route::post('{version}/chassis/bestscore.php', [GameProtocolController::class, 'bestScore'])->where('version', $protocolVersionPattern);
    Route::post('{version}/chassis/communicationlog.php', [GameProtocolController::class, 'communicationLog'])->where('version', $protocolVersionPattern);
    Route::post('{version}/chassis/shoppingresult.php', [GameProtocolController::class, 'shoppingResult'])->where('version', $protocolVersionPattern);
    Route::post('{version}/chassis/crownsdata.php', [GameProtocolController::class, 'crownsData'])->where('version', $protocolVersionPattern);
    Route::post('{version}/chassis/getfolder.php', [GameProtocolController::class, 'getFolder'])->where('version', $protocolVersionPattern);
    Route::post('{version}/chassis/gettelop.php', [GameProtocolController::class, 'getTelop'])->where('version', $protocolVersionPattern);
    Route::post('{version}/chassis/defaultsong.php', [GameProtocolController::class, 'defaultSong'])->where('version', $protocolVersionPattern);
    Route::post('{version}/chassis/foldercheck.php', [GameProtocolController::class, 'folderCheck'])->where('version', $protocolVersionPattern);
    Route::post('{version}/chassis/telopcheck.php', [GameProtocolController::class, 'telopCheck'])->where('version', $protocolVersionPattern);
    Route::post('{version}/chassis/taikojuku.php', [GameProtocolController::class, 'taikojuku'])->where('version', $protocolVersionPattern);
    Route::post('{version}/chassis/songhash.php', [GameProtocolController::class, 'songHash'])->where('version', $protocolVersionPattern);
    Route::post('{version}/chassis/balancecheck.php', [GameProtocolController::class, 'balanceCheck'])->where('version', $protocolVersionPattern);
    Route::post('{version}/chassis/battleuserdata.php', [GameProtocolController::class, 'battleUserData'])->where('version', $protocolVersionPattern);
    Route::post('{version}/chassis/getghostdata.php', [GameProtocolController::class, 'getGhostData'])->where('version', $protocolVersionPattern);
    Route::post('{version}/chassis/getghostscore.php', [GameProtocolController::class, 'getGhostScore'])->where('version', $protocolVersionPattern);
    Route::post('{version}/chassis/recommend.php', [GameProtocolController::class, 'recommend'])->where('version', $protocolVersionPattern);
    Route::post('{version}/chassis/tournamentcheck.php', [GameProtocolController::class, 'tournamentCheck'])->where('version', $protocolVersionPattern);
    Route::post('{version}/chassis/challengecompe.php', [GameProtocolController::class, 'challengeCompe'])->where('version', $protocolVersionPattern);
    Route::post('{version}/chassis/rewardcardcheck.php', [GameProtocolController::class, 'rewardCardCheck'])->where('version', $protocolVersionPattern);
    Route::post('{version}/chassis/rewardexecution.php', [GameProtocolController::class, 'rewardExecution'])->where('version', $protocolVersionPattern);
    Route::post('{version}/chassis/headclerk2.php', [GameProtocolController::class, 'headClerk2'])->where('version', $protocolVersionPattern);
    Route::post('{version}/chassis/getitemshopinfo.php', [GameProtocolController::class, 'getItemShopInfo'])->where('version', $protocolVersionPattern);
    Route::post('{version}/chassis/itempurchase.php', [GameProtocolController::class, 'itemPurchase'])->where('version', $protocolVersionPattern);
    Route::post('{version}/chassis/getbanacoininfo.php', [GameProtocolController::class, 'getBanacoinInfo'])->where('version', $protocolVersionPattern);
    Route::post('{version}/chassis/banacoinpayment.php', [GameProtocolController::class, 'banacoinPayment'])->where('version', $protocolVersionPattern);
    Route::post('{version}/chassis/banacoinerrorlog.php', [GameProtocolController::class, 'banacoinErrorLog'])->where('version', $protocolVersionPattern);
});

// Catch-all so we observe whatever the cabinet hits but we don't yet route.
// Logs path + method + body to storage/logs/mucha.log so we can see what
// test menu probes (e.g. network check 3) need next.
Route::any('{any?}', function (Request $request) {
    Log::channel('mucha')->warning('unhandled cab request', [
        'method' => $request->method(),
        'path' => '/'.ltrim($request->path(), '/'),
        'host' => $request->getHost(),
        'port' => $request->getPort(),
        'query' => $request->query(),
        'form' => $request->all(),
        'body_sha256' => hash('sha256', $request->getContent()),
        'body_hex_prefix' => bin2hex(substr($request->getContent(), 0, 64)),
        'headers' => collect($request->headers->all())->only(['host', 'user-agent', 'content-type', 'content-length'])->all(),
    ]);

    return response()->json(['message' => 'Not Found'], 404);
})->where('any', '.*')->fallback();
