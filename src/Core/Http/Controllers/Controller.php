<?php

namespace Said\ReportHub\Http\Controllers;

use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Routing\Controller as BaseController;

/** Base de los controladores del paquete: no dependen de la de la app. */
abstract class Controller extends BaseController
{
    use AuthorizesRequests;
}
