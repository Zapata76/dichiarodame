<?php

declare(strict_types=1);

/**
 * Purpose: Serves as the sole front controller for the local PHP API.
 * Boundaries:
 * - Must not contain routing, SQL, session, upload, or fiscal domain logic.
 */

use DichiaroDaMe\Kernel\Http\Application;
use DichiaroDaMe\Kernel\Http\Request;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

/** @var Application $application */
$application = require dirname(__DIR__) . '/bootstrap.php';
$application->handle(Request::fromGlobals())->send();
