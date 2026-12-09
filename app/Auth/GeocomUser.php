<?php

namespace App\Auth;

use Illuminate\Auth\GenericUser;
use Illuminate\Foundation\Auth\Access\Authorizable;

class GeocomUser extends GenericUser
{
    use Authorizable;

    public function getAttribute(string $key)
    {
        return $this->{$key} ?? null;
    }

    public function hasRole(string $role): bool
    {
        $roles = $this->getAttribute('roles') ?? [];
        $roles = is_array($roles) ? $roles : [$roles];

        foreach ($roles as $item) {
            $name = is_array($item) ? ($item['nombre'] ?? $item['name'] ?? $item['slug'] ?? null) : $item;
            if ($name === $role) {
                return true;
            }
        }

        return ($this->getAttribute('rol') ?? null) === $role;
    }
}
