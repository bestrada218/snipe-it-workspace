<?php

namespace Tests\Feature\Authentication;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Testing\TestResponse;
use OneLogin\Saml2\Utils;
use PHPUnit\Framework\Attributes\DataProvider;
use RobRichards\XMLSecLibs\XMLSecurityKey;
use Tests\TestCase;

/**
 * Runs a whole SAML response through the library, signature included.
 */
class SamlSignedResponseTest extends TestCase
{
    private const IDP = 'https://idp.example.com';

    private User $user;

    private string $privateKey;

    private string $certificate;

    protected function setUp(): void
    {
        parent::setUp();

        // With no users, every request goes to the first-run setup.
        $this->user = User::factory()->create();
        [$this->privateKey, $this->certificate] = $this->keyPair();
        $certificate = str_replace(['-----BEGIN CERTIFICATE-----', '-----END CERTIFICATE-----', "\n"], '', $this->certificate);

        $this->settings->set([
            'saml_enabled' => 1,
            'saml_idp_metadata' => '<?xml version="1.0"?>'
                .'<md:EntityDescriptor xmlns:md="urn:oasis:names:tc:SAML:2.0:metadata" entityID="'.self::IDP.'">'
                .'<md:IDPSSODescriptor protocolSupportEnumeration="urn:oasis:names:tc:SAML:2.0:protocol">'
                .'<md:KeyDescriptor use="signing"><ds:KeyInfo xmlns:ds="http://www.w3.org/2000/09/xmldsig#"><ds:X509Data>'
                .'<ds:X509Certificate>'.$certificate.'</ds:X509Certificate></ds:X509Data></ds:KeyInfo></md:KeyDescriptor>'
                .'<md:SingleSignOnService Binding="urn:oasis:names:tc:SAML:2.0:bindings:HTTP-Redirect" Location="'.self::IDP.'/sso"/>'
                .'</md:IDPSSODescriptor></md:EntityDescriptor>',
        ]);
        Cache::forget('saml_idp_metadata_cache');
    }

    /**
     * Identity providers still in use sign with SHA-1 as well as SHA-256.
     */
    public static function algorithms(): array
    {
        return [
            'RSA-SHA256' => [XMLSecurityKey::RSA_SHA256],
            'RSA-SHA1' => [XMLSecurityKey::RSA_SHA1],
        ];
    }

    #[DataProvider('algorithms')]
    public function test_signed_response_is_accepted(string $algorithm): void
    {
        $this->postResponse($this->sign($this->response($this->user->username), $algorithm))
            ->assertRedirect(route('login'))
            ->assertSessionHas('saml_login', fn (array $data) => $data['nameId'] === $this->user->username);
    }

    public function test_response_changed_after_signing_is_rejected(): void
    {
        $signed = $this->sign($this->response('user@example.com'));

        $this->assertRejected(str_replace('user@example.com', 'admin@example.com', $signed));
    }

    public function test_response_signed_with_another_key_is_rejected(): void
    {
        [$this->privateKey, $this->certificate] = $this->keyPair();

        $this->assertRejected($this->sign($this->response('user@example.com')));
    }

    public function test_unsigned_response_is_rejected(): void
    {
        $this->assertRejected($this->response('user@example.com'));
    }

    private function assertRejected(string $xml): void
    {
        $this->postResponse($xml)
            ->assertRedirect(route('login'))
            ->assertSessionHas('error')
            ->assertSessionMissing('saml_login');
    }

    private function postResponse(string $xml): TestResponse
    {
        $data = ['SAMLResponse' => base64_encode($xml)];
        // The SAML library reads the superglobal, not Laravel's request.
        $_POST = $data;

        try {
            return $this->post(route('saml.acs'), $data);
        } finally {
            $_POST = [];
        }
    }

    private function sign(string $xml, string $algorithm = XMLSecurityKey::RSA_SHA256): string
    {
        return Utils::addSign($xml, $this->privateKey, $this->certificate, $algorithm);
    }

    /**
     * @return array{0: string, 1: string} Private key and certificate, in PEM
     */
    private function keyPair(): array
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048]);
        $certificate = openssl_csr_sign(openssl_csr_new(['commonName' => 'idp.example.com'], $key), null, $key, 1);
        openssl_pkey_export($key, $privateKeyPem);
        openssl_x509_export($certificate, $certificatePem);

        return [$privateKeyPem, $certificatePem];
    }

    private function response(string $nameId): string
    {
        $acs = route('saml.acs');
        $audience = config('app.url');
        $now = gmdate('Y-m-d\TH:i:s\Z');
        $later = gmdate('Y-m-d\TH:i:s\Z', time() + 300);
        $idp = self::IDP;

        return <<<XML
            <samlp:Response xmlns:samlp="urn:oasis:names:tc:SAML:2.0:protocol" xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion" ID="_response" Version="2.0" IssueInstant="$now" Destination="$acs"><saml:Issuer>$idp</saml:Issuer><samlp:Status><samlp:StatusCode Value="urn:oasis:names:tc:SAML:2.0:status:Success"/></samlp:Status><saml:Assertion ID="_assertion" Version="2.0" IssueInstant="$now"><saml:Issuer>$idp</saml:Issuer><saml:Subject><saml:NameID Format="urn:oasis:names:tc:SAML:1.1:nameid-format:unspecified">$nameId</saml:NameID><saml:SubjectConfirmation Method="urn:oasis:names:tc:SAML:2.0:cm:bearer"><saml:SubjectConfirmationData NotOnOrAfter="$later" Recipient="$acs"/></saml:SubjectConfirmation></saml:Subject><saml:Conditions NotBefore="$now" NotOnOrAfter="$later"><saml:AudienceRestriction><saml:Audience>$audience</saml:Audience></saml:AudienceRestriction></saml:Conditions><saml:AuthnStatement AuthnInstant="$now" SessionIndex="_session"><saml:AuthnContext><saml:AuthnContextClassRef>urn:oasis:names:tc:SAML:2.0:ac:classes:Password</saml:AuthnContextClassRef></saml:AuthnContext></saml:AuthnStatement></saml:Assertion></samlp:Response>
            XML;
    }
}
