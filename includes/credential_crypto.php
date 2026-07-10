<?php
define('CRED_KEY', 'hirelock_super_secret_key_32chars!');
define('CRED_IV', substr(hash('sha256', 'hirelock_iv'), 0, 16));

function encryptCredential($plain) {
    return openssl_encrypt($plain, 'AES-256-CBC', CRED_KEY, 0, CRED_IV);
}

function decryptCredential($encrypted) {
    return openssl_decrypt($encrypted, 'AES-256-CBC', CRED_KEY, 0, CRED_IV);
}
