<?php
namespace app\exceptions;

class CartException extends \RuntimeException
{
    private array $details;

    public function __construct(string $message, array $details = [], int $code = 0, ?\Throwable $prev = null)
    {
        parent::__construct($message, $code, $prev);
        $this->details = $details;
    }

    public function getDetails(): array
    {
        return $this->details;
    }
}