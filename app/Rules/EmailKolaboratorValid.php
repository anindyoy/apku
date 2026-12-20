<?php

namespace App\Rules;

use App\Models\User;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

// Validasi email kolaborator terdaftar: bila email sudah terdaftar, pastikan bukan
// email sendiri, admin, atau belum terverifikasi. Email belum terdaftar lolos karena
// akan diteruskan sebagai undangan pendaftaran.
class EmailKolaboratorValid implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (blank($value)) {
            return;
        }

        $email = trim((string) $value);
        $pengguna = User::where('email', $email)->first();

        if ($pengguna === null) {
            return;
        }

        if ($pengguna->id === auth()->id() || $pengguna->isAdmin() || $pengguna->email_verified_at === null) {
            $fail('Email terdaftar namun tidak dapat menjadi kolaborator (bukan email sendiri, admin, atau belum terverifikasi).');
        }
    }
}
