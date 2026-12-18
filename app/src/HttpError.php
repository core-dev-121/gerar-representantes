<?php
declare(strict_types=1);

namespace App;

/** Erro que vira resposta JSON com o status HTTP indicado. */
final class HttpError extends \RuntimeException
{
    public int $status;
    public array $extra;

    public function __construct(string $message, int $status = 400, array $extra = [])
    {
        parent::__construct($message);
        $this->status = $status;
        $this->extra = $extra;
    }
}
