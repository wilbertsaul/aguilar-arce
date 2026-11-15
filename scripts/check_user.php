<?php
require __DIR__.'/../vendor/autoload.php';
$app = require_once __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$u = App\Models\User::where('email','prueba@bytsolution.com')->first();
$c = App\Models\SireCredencial::where('user_id',$u->id)->count();
echo 'prueba user id='.$u->id.' creds='.$c.PHP_EOL;