<?php

$JWT_SECRET = "rukma_super_secret_key"; // keep safe

function generate_jwt($payload, $expirySeconds = 86400) {
    global $JWT_SECRET;

    $payload['exp'] = time() + $expirySeconds;

    $base64Header = base64_encode(json_encode(["alg"=>"HS256","typ"=>"JWT"]));
    $base64Payload = base64_encode(json_encode($payload));

    $signature = hash_hmac(
        'sha256',
        $base64Header . "." . $base64Payload,
        $JWT_SECRET,
        true
    );

    $base64Signature = base64_encode($signature);

    return $base64Header . "." . $base64Payload . "." . $base64Signature;
}

function decode_jwt($token) {
    global $JWT_SECRET;

    $parts = explode('.', $token);
    if (count($parts) !== 3) return false;

    [$header, $payload, $signature] = $parts;

    $validSignature = base64_encode(
        hash_hmac('sha256', $header.".".$payload, $JWT_SECRET, true)
    );

    if (!hash_equals($validSignature, $signature)) return false;

    $data = json_decode(base64_decode($payload), true);
    if (!$data || $data['exp'] < time()) return false;

    return $data;
}
