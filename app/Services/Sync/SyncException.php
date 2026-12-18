<?php

namespace App\Services\Sync;

use Exception;

class SyncException extends Exception
{
    public function __construct(
        public string $errorCode,
        string $message,
        public int $status = 422,
        public array $details = [],
    ) {
        parent::__construct($message);
    }

    public function toArray(): array
    {
        $payload = [
            'code' => $this->errorCode,
            'message' => $this->getMessage(),
        ];

        if (! empty($this->details)) {
            $payload['details'] = $this->details;

            if ($this->errorCode === 'identity_exists') {
                $payload['existing_sso_id'] = $this->details['existing_sso_id'] ?? null;
                $payload['field'] = $this->details['field'] ?? null;
            }

            if ($this->errorCode === 'validation_failed' && isset($this->details['errors'])) {
                $payload['errors'] = $this->details['errors'];
            }
        }

        return $payload;
    }
}
