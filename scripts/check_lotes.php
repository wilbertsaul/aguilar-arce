<?php
require __DIR__.'/../vendor/autoload.php';
$app = require_once __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

foreach (App\Models\Lote::orderBy('id')->get() as $l) {
    echo "lote {$l->id} user={$l->user_id} ruc={$l->ruc} per={$l->periodo} estado={$l->estado} tot={$l->total_items} ok={$l->items_ok} err={$l->items_error} zip=".($l->zipDisponible()?'si':'no').PHP_EOL;
}
echo 'jobs pending='.DB::table('jobs')->count().PHP_EOL;
echo 'failed='.DB::table('failed_jobs')->count().PHP_EOL;
