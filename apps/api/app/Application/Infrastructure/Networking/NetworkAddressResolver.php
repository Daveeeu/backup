<?php

namespace App\Application\Infrastructure\Networking;

interface NetworkAddressResolver
{
    /**
     * @return list<string>
     */
    public function resolve(string $host): array;
}
