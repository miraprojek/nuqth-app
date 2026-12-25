<?php

namespace App\Support\Cadangan;

use RuntimeException;

/** Kegagalan backup atau pemulihan dengan pesan yang aman ditampilkan ke operator. */
final class CadanganGagal extends RuntimeException {}
