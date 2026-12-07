<?php

namespace App\Http\Controllers;

use Illuminate\Foundation\Auth\Access\AuthorizesRequests;

/**
 * Implements controller logic used by the Laravel application.
 */
abstract class Controller
{
    use AuthorizesRequests;
}
