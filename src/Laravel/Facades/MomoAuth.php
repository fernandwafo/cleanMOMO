<?php

namespace CleanMOMO\Laravel\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * MomoAuth — Facade Laravel pour MomoVerifier
 *
 * Usage :
 *   use CleanMOMO\Laravel\Facades\MomoAuth;
 *
 *   $result = MomoAuth::verifyScreenshot('/path/to/receipt.jpg');
 *   $result = MomoAuth::verifyText('Vous avez recu 5000 XAF...');
 *
 * @method static array verifyScreenshot(string $image_path)
 * @method static array verifyText(string $text)
 *
 * @see \CleanMOMO\MomoVerifier
 */
class MomoAuth extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return 'momo.auth';
    }
}
