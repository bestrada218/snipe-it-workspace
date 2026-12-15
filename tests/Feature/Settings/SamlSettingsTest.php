<?php

namespace Tests\Feature\Settings;

use App\Models\Setting;
use App\Models\User;
use Tests\TestCase;

class SamlSettingsTest extends TestCase
{
    private const IDP_METADATA = '<?xml version="1.0"?>'
        .'<md:EntityDescriptor xmlns:md="urn:oasis:names:tc:SAML:2.0:metadata" entityID="https://idp.example.com">'
        .'<md:IDPSSODescriptor protocolSupportEnumeration="urn:oasis:names:tc:SAML:2.0:protocol">'
        .'<md:SingleSignOnService Binding="urn:oasis:names:tc:SAML:2.0:bindings:HTTP-Redirect" Location="https://idp.example.com/sso"/>'
        .'</md:IDPSSODescriptor></md:EntityDescriptor>';

    public function test_new_certificate_uses_a_3072_bit_key(): void
    {
        $this->save()->assertSessionHasNoErrors();

        $settings = Setting::first();
        $key = openssl_pkey_get_details(openssl_pkey_get_private($settings->saml_sp_privatekey));

        $this->assertSame(3072, $key['bits']);
        $this->assertTrue(openssl_x509_check_private_key($settings->saml_sp_x509cert, $settings->saml_sp_privatekey));
    }

    public function test_saving_again_keeps_the_existing_certificate(): void
    {
        $this->save();
        $certificate = Setting::first()->saml_sp_x509cert;

        $this->save(['saml_sp_x509cert' => $certificate]);

        $this->assertNotEmpty($certificate);
        $this->assertSame($certificate, Setting::first()->saml_sp_x509cert);
    }

    private function save(array $data = [])
    {
        return $this->actingAs(User::factory()->superuser()->create())
            ->post(route('settings.saml.save'), [
                'saml_enabled' => '1',
                'saml_idp_metadata' => self::IDP_METADATA,
                ...$data,
            ]);
    }
}
