<?php
require __DIR__.'/../vendor/autoload.php';
$app = require_once __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$u = App\Models\User::where('email','prueba@bytsolution.com')->first();
$cred = App\Models\SireCredencial::where('user_id',$u->id)->first();

$lote = App\Models\Lote::create([
    'user_id' => $u->id,
    'ruc' => $cred->ruc,
    'periodo' => '202609',
    'tipo_libro' => 'rce',
    'estado' => 'pendiente',
]);
echo "lote creado id={$lote->id}".PHP_EOL;
App\Jobs\ListarPropuestaRce::dispatch($lote->id);
echo "job listar dispatched".PHP_EOL;
