<?php

declare(strict_types=1);

namespace App\Laravel;

use RuntimeException;

/**
 * Laravel tidak bisa dihubungi (server mati, timeout) atau membalas 5xx / bukan JSON.
 */
final class LaravelUnavailableException extends RuntimeException
{
}
