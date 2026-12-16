<?php

declare(strict_types=1);

namespace App\Modules\Signatures;

final readonly class SignatureResult
{
    public function __construct(
        public SignatureStatus $status,
        public string $message,
        public ?string $header = null,
        public ?int $timestamp = null,
    ) {}

    /**
     * @return array{status: string, valid: bool, message: string, header: string|null, timestamp: int|null}
     */
    public function toArray(): array
    {
        return [
            'status' => $this->status->value,
            'valid' => $this->status === SignatureStatus::Valid,
            'message' => $this->message,
            'header' => $this->header,
            'timestamp' => $this->timestamp,
        ];
    }
}
