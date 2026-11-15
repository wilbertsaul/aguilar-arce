<?php
require __DIR__.'/../vendor/autoload.php';
$app = require_once __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$hash = hash('sha256', '20615887537|01|E001|30');
$c = App\Models\ComprobanteCache::where('hash', $hash)->first();
if ($c) {
    echo "cache id={$c->id} xml={$c->xml_path} cdr={$c->cdr_path} pdf={$c->pdf_path} hits={$c->hits}".PHP_EOL;
    foreach (['xml_path','cdr_path','pdf_path'] as $p) {
        if ($c->$p) echo "  $p exists=".(Illuminate\Support\Facades\Storage::disk('local')->exists($c->$p)?'si':'no').PHP_EOL;
    }
} else { echo "no cache".PHP_EOL; }

$l = App\Models\Lote::find(6);
$path = Illuminate\Support\Facades\Storage::disk('local')->path($l->archivo_path);
$zip = new ZipArchive;
if ($zip->open($path) === true) {
    echo "lote6 zip entries=".$zip->numFiles.PHP_EOL;
    for ($i=0;$i<$zip->numFiles;$i++) { $n=$zip->getNameIndex($i); if (strpos($n,'20615887537')!==false) echo "  $n".PHP_EOL; }
    $zip->close();
}

$con = App\Models\Consumo::where('user_id',4)->where('serie','E001')->where('correlativo','30')->orderByDesc('id')->first();
if ($con) echo "consumo cj={$con->creditos_jsonpe} docs=".json_encode($con->documentos).PHP_EOL;
