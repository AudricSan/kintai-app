<?php

use App\Providers\AppServiceProvider;
use App\Providers\PluginServiceProvider;
use App\Providers\TenancyServiceProvider;

return [
    AppServiceProvider::class,
    TenancyServiceProvider::class,
    PluginServiceProvider::class,
];
