<?php

namespace App\Modules\Integrations\Http;

/** Describes one outbound paid request for ProviderHttpClient. Contains no credentials. */
final readonly class ProviderCall
{
    /**
     * @param  array<string, mixed>  $fingerprint  Normalized request parameters used for de-duplication. Never put secrets here.
     */
    public function __construct(
        public string $provider,
        public string $operation,
        public array $fingerprint,
        public ?string $requestType = null,
    ) {}

    public function hash(): string
    {
        return hash('sha256', $this->provider.'|'.$this->operation.'|'.json_encode($this->fingerprint));
    }
}
