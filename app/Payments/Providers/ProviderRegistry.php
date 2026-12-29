<?php

namespace App\Payments\Providers;

use InvalidArgumentException;

class ProviderRegistry
{
    /**
     * Pseudo provider for uploads: try every adapter, keep the first that verifies.
     */
    public const AUTO = 'auto';

    /**
     * @return array<string, string> provider key => display name
     */
    public function options(): array
    {
        return collect(config('gateway.providers'))->map(fn (array $provider) => $provider['name'])->all();
    }

    public function has(string $key): bool
    {
        return config("gateway.providers.{$key}") !== null;
    }

    /**
     * @param  array<string, mixed>  $overrides  per-account rule values (null = use the provider's own)
     */
    public function make(string $key, array $overrides = []): QrProvider
    {
        $config = config("gateway.providers.{$key}");

        if ($config === null) {
            throw new InvalidArgumentException("Unknown QR provider [{$key}].");
        }

        $rules = array_replace($config['rules'] ?? [], array_filter($overrides, fn ($value) => $value !== null));

        return new $config['adapter']($key, $rules);
    }

    /**
     * QR modes an account on this provider can choose from (empty when the
     * format has a single way of building a payment QR).
     *
     * @return array<string, array{0: string, 1: string}>
     */
    public function qrModes(string $key): array
    {
        return $this->has($key) && is_a(config("gateway.providers.{$key}.adapter"), EmvcoMpmProvider::class, true)
            ? EmvcoMpmProvider::MODES
            : [];
    }

    /** The provider's default QR mode, or null when it has no modes. */
    public function defaultQrMode(string $key): ?string
    {
        if ($this->qrModes($key) === []) {
            return null;
        }

        $provider = $this->make($key);

        return $provider instanceof EmvcoMpmProvider ? $provider->mode() : null;
    }
}
