
<?php

$host = 'mail.rebbastudio.com';
$port = 587;

$socket = stream_socket_client(
    "tcp://{$host}:{$port}",
    $errno,
    $errstr,
    15
);

if (!$socket) {
    die("Connection failed: $errstr ($errno)\n");
}

stream_set_blocking($socket, true);
stream_set_timeout($socket, 15);

function readResponse($socket)
{
    $response = '';

    while (true) {
        $read = [$socket];
        $write = null;
        $except = null;

        $ready = stream_select($read, $write, $except, 15);

        if ($ready === false || $ready === 0) {
            echo "Response timeout.\n";
            break;
        }

        $line = fgets($socket);

        if ($line === false) {
            break;
        }

        $response .= $line;

        // Stop when the final SMTP response line arrives.
        if (preg_match('/^\d{3} /', $line)) {
            break;
        }
    }

    return $response;
}

echo "1. SERVER GREETING:\n";
echo readResponse($socket);

echo "\n2. EHLO RESPONSE:\n";
fwrite($socket, "EHLO localhost\r\n");
echo readResponse($socket);

echo "\n3. STARTTLS RESPONSE:\n";
fwrite($socket, "STARTTLS\r\n");
echo readResponse($socket);

echo "\n4. TLS HANDSHAKE:\n";

$result = stream_socket_enable_crypto(
    $socket,
    true,
    STREAM_CRYPTO_METHOD_TLS_CLIENT
);

var_dump($result);

echo $result === true
    ? "STARTTLS SUCCESSFUL\n"
    : "STARTTLS FAILED\n";

fclose($socket);
