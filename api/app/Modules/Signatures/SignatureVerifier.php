<?php

declare(strict_types=1);

namespace App\Modules\Signatures;

use App\Modules\Bins\Enums\SignatureScheme as SchemeName;
use App\Modules\Bins\Models\Bin;
use App\Modules\Capture\Contracts\CapturedRequestData;
use App\Modules\Signatures\Schemes\GithubScheme;
use App\Modules\Signatures\Schemes\HmacSha256Scheme;
use App\Modules\Signatures\Schemes\SignatureScheme;
use App\Modules\Signatures\Schemes\StripeScheme;
use Illuminate\Contracts\Config\Repository as Config;

final readonly class SignatureVerifier
{
    public function __construct(private Config $config) {}

    public function verify(Bin $bin, CapturedRequestData $request): SignatureResult
    {
        $secret = $bin->signature_secret_encrypted;

        if ($bin->signature_scheme === null || $secret === null || $secret === '') {
            return new SignatureResult(SignatureStatus::NotConfigured, 'Pick a scheme and paste the signing secret in the bin settings.');
        }

        return $this->scheme($bin->signature_scheme)->verify($request, $secret);
    }

    private function scheme(SchemeName $name): SignatureScheme
    {
        return match ($name) {
            SchemeName::HmacSha256 => new HmacSha256Scheme,
            SchemeName::Github => new GithubScheme,
            SchemeName::Stripe => new StripeScheme($this->config->integer('hookscope.stripe_tolerance_seconds')),
        };
    }
}
