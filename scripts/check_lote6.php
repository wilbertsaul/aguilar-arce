<?php
require __DIR__.'/../vendor/autoload.php';
$app = require_once __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$l = App\Models\Lote::find(8);
echo "lote8 estado={$l->estado} ok={$l->items_ok} err={$l->items_error} cj={$l->creditos_jsonpe} zip=".($l->zipDisponible()?'si':'no').PHP_EOL;
foreach (App\Models\LoteItem::where('lote_id',8)->get() as $it) {
    echo "  {$it->ruc_emisor} {$it->tipo_comprobante} {$it->serie}-{$it->correlativo} estado={$it->estado} origen={$it->origen} cj={$it->creditos_jsonpe}".PHP_EOL;
}
