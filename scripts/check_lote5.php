<?php
require __DIR__.'/../vendor/autoload.php';
$app = require_once __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$l = App\Models\Lote::find(5);
echo "lote5 estado={$l->estado} ok={$l->items_ok} err={$l->items_error} cj={$l->creditos_jsonpe} zip={$l->archivo_path} nombre={$l->archivo_nombre}".PHP_EOL;
foreach (App\Models\LoteItem::where('lote_id',5)->get() as $it) {
    echo "  {$it->ruc_emisor} {$it->tipo_comprobante} {$it->serie}-{$it->correlativo} estado={$it->estado} origen={$it->origen} cj={$it->creditos_jsonpe} err=".($it->error?:'-').PHP_EOL;
}
$path = Illuminate\Support\Facades\Storage::disk('local')->path($l->archivo_path);
echo "zip exists=".(file_exists($path)?'si '.filesize($path).' bytes':'no').PHP_EOL;
$zip = new ZipArchive; 
if ($zip->open($path) === true) { echo "entries=".$zip->numFiles.PHP_EOL; for($i=0;$i<min($zip->numFiles,20);$i++) echo "  ".$zip->getNameIndex($i).PHP_EOL; $zip->close(); }
