<?php

namespace App\Libraries;

final class DiagnosticoVersionException extends \RuntimeException
{
    /** @var list<array<string, mixed>> */
    public array $errors;

    public int $status;

    /**
     * @param list<array<string, mixed>> $errors
     */
    public function __construct(string $message, int $status = 422, array $errors = [])
    {
        parent::__construct($message);
        $this->status = $status;
        $this->errors = $errors;
    }
}
