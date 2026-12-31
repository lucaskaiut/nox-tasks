<?php

namespace Tests\Concerns;

use CBOR\ByteStringObject;
use CBOR\MapObject;
use CBOR\NegativeIntegerObject;
use CBOR\TextStringObject;
use CBOR\UnsignedIntegerObject;

/**
 * Aparelho de mentira: gera chave e assinaturas reais, como um celular faria.
 */
trait FakesAuthenticator
{
    /**
     * @return array{key: \OpenSSLAsymmetricKey, id: string, userHandle: string}
     */
    protected function newDevice(string $userHandle = ''): array
    {
        return [
            'key' => openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']),
            'id' => random_bytes(32),
            'userHandle' => $userHandle,
        ];
    }

    protected function attest(array $device, array $options, string $origin, bool $verified = true): array
    {
        $ec = openssl_pkey_get_details($device['key'])['ec'];
        $cose = MapObject::create()
            ->add(UnsignedIntegerObject::create(1), UnsignedIntegerObject::create(2))
            ->add(UnsignedIntegerObject::create(3), NegativeIntegerObject::create(-7))
            ->add(NegativeIntegerObject::create(-1), UnsignedIntegerObject::create(1))
            ->add(NegativeIntegerObject::create(-2), ByteStringObject::create(str_pad($ec['x'], 32, "\0", STR_PAD_LEFT)))
            ->add(NegativeIntegerObject::create(-3), ByteStringObject::create(str_pad($ec['y'], 32, "\0", STR_PAD_LEFT)));

        $authData = hash('sha256', $options['rp']['id'], true)
            .chr($verified ? 0x45 : 0x41).pack('N', 0)
            .str_repeat("\0", 16).pack('n', strlen($device['id'])).$device['id'].$cose;

        $attestation = MapObject::create()
            ->add(TextStringObject::create('fmt'), TextStringObject::create('none'))
            ->add(TextStringObject::create('attStmt'), MapObject::create())
            ->add(TextStringObject::create('authData'), ByteStringObject::create($authData));

        return $this->credential($device, [
            'clientDataJSON' => $this->b64($this->clientData('webauthn.create', $options['challenge'], $origin)),
            'attestationObject' => $this->b64((string) $attestation),
            'transports' => ['internal'],
        ]);
    }

    protected function assert(array $device, array $options, string $origin, bool $verified = true): array
    {
        $clientData = $this->clientData('webauthn.get', $options['challenge'], $origin);
        $authData = hash('sha256', $options['rpId'], true).chr($verified ? 0x05 : 0x01).pack('N', 0);
        openssl_sign($authData.hash('sha256', $clientData, true), $signature, $device['key'], OPENSSL_ALGO_SHA256);

        return $this->credential($device, [
            'clientDataJSON' => $this->b64($clientData),
            'authenticatorData' => $this->b64($authData),
            'signature' => $this->b64($signature),
            'userHandle' => $device['userHandle'],
        ]);
    }

    private function credential(array $device, array $response): array
    {
        return [
            'id' => $this->b64($device['id']),
            'rawId' => $this->b64($device['id']),
            'type' => 'public-key',
            'response' => $response,
            'clientExtensionResults' => [],
        ];
    }

    private function clientData(string $type, string $challenge, string $origin): string
    {
        return json_encode(compact('type', 'challenge', 'origin') + ['crossOrigin' => false], JSON_UNESCAPED_SLASHES);
    }

    private function b64(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
