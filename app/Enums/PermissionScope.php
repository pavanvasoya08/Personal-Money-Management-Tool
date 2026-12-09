<?php

namespace App\Enums;

/** own = the holder's own workspace only; admin = administrative data, never financial records. */
enum PermissionScope: string
{
    case Own = 'own';
    case Admin = 'admin';
}
