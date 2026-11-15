<?php
require __DIR__.'/../vendor/autoload.php';
$app = require_once __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$hash = hash('sha256', '20615887537|01|E001|30');
$c = App\Models\ComprobanteCache::where('hash', $hash)->first();
if ($c) {
    foreach (['xml_path','cdr_path','pdf_path'] as $p) {
        if ($c->$p && Illuminate\Support\Facades\Storage::disk('local')->exists($c->$p)) {
            Illuminate\Support\Facades\Storage::disk('local')->delete($c->$p);
        }
    }
    $c->delete();
    echo "cache borrado".PHP_EOL;
}

$u = App\Models\User::where('email','prueba@bytsolution.com')->first();
$cred = App\Models\SireCredencial::where('user_id',$u->id)->first();
$lote = App\Models\Lote::create([
    'user_id' => $u->id, 'ruc' => $cred->ruc, 'periodo' => '202609',
    'tipo_libro' => 'rce', 'estado' => 'pendiente',
]);
echo "lote nuevo id={$lote->id}".PHP_EOL;
App\Jobs\ListarPropuestaRce::dispatch($lote->id);
echo "dispatched".PHP_EOL;
