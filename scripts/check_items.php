<?php
require __DIR__.'/../vendor/autoload.php';
$app = require_once __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$rows = \App\Models\LoteItem::where('lote_id', 3)->get(['estado','error']);
$seen = [];
foreach ($rows as $r) {
    $key = $r->estado . '|' . $r->error;
    if (!isset($seen[$key])) {
        $seen[$key] = 0;
    }
    $seen[$key]++;
}
foreach ($seen as $k => $v) {
    echo "$v x $k\n";
}