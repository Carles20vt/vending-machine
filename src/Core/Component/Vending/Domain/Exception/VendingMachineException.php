<?php

declare(strict_types=1);

namespace App\Core\Component\Vending\Domain\Exception;

use DomainException;

/**
 * Base of every refusal of the vending machine domain (ADR 0002).
 *
 * Subclasses are named after the action that could not happen, and their
 * static constructors start with "because" and state the reason.
 */
abstract class VendingMachineException extends DomainException
{
    /**
     * @param array<string, scalar> $context
     */
    final protected function __construct(
        string $message,
        private readonly string $errorCode,
        private readonly array $context = [],
    ) {
        parent::__construct($message);
    }

    /**
     * Stable identifier of the reason, for adapters to translate.
     */
    final public function errorCode(): string
    {
        return $this->errorCode;
    }

    /**
     * @return array<string, scalar>
     */
    final public function context(): array
    {
        return $this->context;
    }
}
