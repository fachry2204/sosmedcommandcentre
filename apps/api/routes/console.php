<?php

use Illuminate\\Support\\Facades\\Artisan;

Artisan::command('app:about', function (): void {
    $this->comment('Sosmed Command Center API');
})->purpose('Display application information');
