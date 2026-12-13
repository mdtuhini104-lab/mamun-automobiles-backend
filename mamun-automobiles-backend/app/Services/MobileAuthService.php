<?php

namespace App\Services;

class MobileAuthService
{
    public function __construct(private AuthService $authService)
    {
    }

    public function login(array $credentials, string $ip): array
    {
        $result = $this->authService->login($credentials, $ip);

        return [
            'success' => true,
            'token' => $result['token'],
            'user' => $result['user'],
        ];
    }
}
