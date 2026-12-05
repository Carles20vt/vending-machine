<?php

declare(strict_types=1);

namespace App\Core\Port;

/**
 * An instruction to the application. It returns nothing; a refusal arrives
 * as the domain's named exception (ADR 0008).
 */
interface Command {}
