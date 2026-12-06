<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Provider */
class ProviderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $config = $this->config;

        if (is_array($config) && isset($config['slotegrator']['merchant_key']) && is_string($config['slotegrator']['merchant_key'])) {
            $config['slotegrator']['merchant_key'] = '********';
        }

        if (is_array($config) && isset($config['resend']['api_key']) && is_string($config['resend']['api_key'])) {
            $config['resend']['api_key'] = '********************';
        }

        if (is_array($config) && isset($config['cpay']['private_key']) && is_string($config['cpay']['private_key'])) {
            $config['cpay']['private_key'] = '********';
        }

        if (is_array($config) && isset($config['oauth']['client_secret']) && is_string($config['oauth']['client_secret'])) {
            $config['oauth']['client_secret'] = '********';
        }

        if (is_array($config) && isset($config['gamingdbx']) && is_array($config['gamingdbx'])) {
            $config['gamingdbx']['api_key_configured'] = $this->relationLoaded('credentials')
                && $this->credentials->contains(fn ($credential): bool => $credential->name === 'api_key');
        }

        return [
            'id' => $this->id,
            'name' => $this->name,
            'display_name' => $this->display_name,
            'deposit_description' => $this->deposit_description,
            'withdrawal_description' => $this->withdrawal_description,
            'display_icon' => $this->display_icon,
            'sort_order' => $this->sort_order,
            'slug' => $this->slug,
            'type' => $this->type,
            'is_active' => $this->is_active,
            'config' => $config,
        ];
    }
}
