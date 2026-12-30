<?php

use App\Providers\AppServiceProvider;
use MongoDB\Laravel\MongoDBBusServiceProvider;
use MongoDB\Laravel\MongoDBServiceProvider;

return [
    AppServiceProvider::class,
    MongoDBServiceProvider::class,
    MongoDBBusServiceProvider::class,
];
