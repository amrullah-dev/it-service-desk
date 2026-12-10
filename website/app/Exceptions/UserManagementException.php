<?php

namespace App\Exceptions;

use DomainException;

/**
 * Dilempar UserManagementService saat aksi kelola akun melanggar aturan bisnis,
 * misalnya menonaktifkan Technician yang masih memegang tiket aktif.
 * Pesannya aman ditampilkan ke Manager.
 */
class UserManagementException extends DomainException
{
}
