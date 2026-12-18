<?php

/*
|--------------------------------------------------------------------------
| Password hashing
|--------------------------------------------------------------------------
|
| Only what kOS changes from Laravel's defaults (vendor/laravel/framework/config/hashing.php).
|
*/

return [

    // Laravel rehashes a password at login when its stored hash uses older settings. Production's
    // hashes are bcrypt cost 10 and new ones are cost 12 (BCRYPT_ROUNDS), so every member's first
    // login after the Laravel 13 upgrade would rewrite their hash, and each rewrite would be one
    // more audit entry. Off: old hashes keep working, and a member gets a cost-12 hash the next
    // time they change their password.
    'rehash_on_login' => false,

];
