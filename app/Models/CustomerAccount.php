<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Foundation\Auth\User as Authenticatable;

/**
 * A client's own sign-in for the website: their orders, visits, invoices and forms.
 * Separate from staff users, and shared by every branch of the organization.
 */
#[Fillable(['organization_id', 'name', 'email', 'phone', 'password'])]
#[Hidden(['password', 'remember_token', 'verification_code'])]
class CustomerAccount extends Authenticatable
{
    protected function casts(): array
    {
        return ['email_verified_at' => 'datetime', 'verification_sent_at' => 'datetime', 'password' => 'hashed'];
    }

    public function isVerified(): bool
    {
        return $this->email_verified_at !== null;
    }
}
