<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RobRichards\XMLSecLibs\XMLSecurityDSig;
use RobRichards\XMLSecLibs\XMLSecurityKey;
use Tests\TestCase;

/** SSO dengan SAML 2.0: jawaban penyedia ditandatangani dengan kunci buatan sendiri. */
class SamlTest extends TestCase
{
    use RefreshDatabase;

    private static ?array $keys = null;

    private static function pair(): array
    {
        $k = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_x509_export(openssl_csr_sign(openssl_csr_new(['commonName' => 'idp.uji'], $k), null, $k, 30), $cert);
        openssl_pkey_export($k, $pem);

        return [$pem, $cert];
    }

    private function response(Workspace $w, string $id, array $o = []): string
    {
        [$pem] = $o['key'] ?? self::$keys;
        $t = fn (int $s) => gmdate('Y-m-d\TH:i:s\Z', time() + $s);
        $acs = $o['acs'] ?? route('sso.acs', $w->slug);
        $aud = $o['aud'] ?? route('sso.meta', $w->slug);
        $email = $o['email'] ?? 'baru@kopi.co.id';
        $xml = '<samlp:Response xmlns:samlp="urn:oasis:names:tc:SAML:2.0:protocol" xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion" ID="_r1" Version="2.0" IssueInstant="'.$t(0).'" Destination="'.$acs.'" InResponseTo="'.$id.'"><saml:Issuer>https://idp.uji/saml</saml:Issuer><samlp:Status><samlp:StatusCode Value="urn:oasis:names:tc:SAML:2.0:status:Success"/></samlp:Status>'
            .'<saml:Assertion ID="_a1" Version="2.0" IssueInstant="'.$t(0).'"><saml:Issuer>'.($o['issuer'] ?? 'https://idp.uji/saml').'</saml:Issuer><saml:Subject><saml:NameID Format="urn:oasis:names:tc:SAML:1.1:nameid-format:emailAddress">'.$email.'</saml:NameID><saml:SubjectConfirmation Method="urn:oasis:names:tc:SAML:2.0:cm:bearer"><saml:SubjectConfirmationData InResponseTo="'.$id.'" NotOnOrAfter="'.$t($o['ttl'] ?? 300).'" Recipient="'.$acs.'"/></saml:SubjectConfirmation></saml:Subject>'
            .'<saml:Conditions NotBefore="'.$t(-600).'" NotOnOrAfter="'.$t($o['ttl'] ?? 300).'"><saml:AudienceRestriction><saml:Audience>'.$aud.'</saml:Audience></saml:AudienceRestriction></saml:Conditions><saml:AuthnStatement AuthnInstant="'.$t(0).'"><saml:AuthnContext><saml:AuthnContextClassRef>urn:oasis:names:tc:SAML:2.0:ac:classes:Password</saml:AuthnContextClassRef></saml:AuthnContext></saml:AuthnStatement><saml:AttributeStatement><saml:Attribute Name="displayName"><saml:AttributeValue>Orang Baru</saml:AttributeValue></saml:Attribute></saml:AttributeStatement></saml:Assertion></samlp:Response>';
        $d = new \DOMDocument;
        $d->loadXML($xml);
        if (empty($o['unsigned'])) {
            $as = $d->getElementsByTagName('Assertion')->item(0);
            $s = new XMLSecurityDSig;
            $s->setCanonicalMethod(XMLSecurityDSig::EXC_C14N);
            $s->addReference($as, XMLSecurityDSig::SHA256, ['http://www.w3.org/2000/09/xmldsig#enveloped-signature', XMLSecurityDSig::EXC_C14N], ['id_name' => 'ID', 'overwrite' => false]);
            $k = new XMLSecurityKey(XMLSecurityKey::RSA_SHA256, ['type' => 'private']);
            $k->loadKey($pem);
            $s->sign($k);
            $s->insertSignature($as, $as->getElementsByTagName('Subject')->item(0));
        }
        $out = $d->saveXML();
        if (isset($o['swap'])) {
            $out = str_replace($email, $o['swap'], $out);
        }

        return base64_encode($out);
    }

    private function login(Workspace $w, array $o = [])
    {
        $to = $this->get('/masuk/sso/'.$w->slug)->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith('https://idp.uji/masuk?', $to);
        parse_str(parse_url($to, PHP_URL_QUERY), $q);
        preg_match('/ID="([^"]+)"/', gzinflate(base64_decode($q['SAMLRequest'])), $m);
        $post = ['SAMLResponse' => $this->response($w, $o['id'] ?? $m[1], $o), 'RelayState' => $q['RelayState']];
        $r = $this->post('/masuk/saml/'.$w->slug, $post)->assertRedirect();
        // Jawaban yang sama tidak bisa dipakai dua kali.
        $this->assertStringContainsString('sso=sesi', $this->post('/masuk/saml/'.$w->slug, $post)->headers->get('Location'));

        return $r;
    }

    public function test_saml_memeriksa_jawaban_lalu_memasukkan_anggota(): void
    {
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        $w = $this->demo();
        self::$keys = self::pair();
        $w->putSettings(['sso.on' => true, 'sso.type' => 'saml', 'sso.saml_entity' => 'https://idp.uji/saml', 'sso.saml_url' => 'https://idp.uji/masuk', 'sso.saml_cert' => self::$keys[1], 'sso.domains' => 'kopi.co.id', 'sso.auto' => true, 'sso.role' => 'agent']);
        $this->get('/masuk/saml/'.$w->slug.'/metadata')->assertOk()->assertSee('/masuk/saml/'.$w->slug, false);
        foreach (['tanpa tanda tangan' => ['unsigned' => true], 'kunci lain' => ['key' => self::pair()], 'isi diubah' => ['swap' => 'owner@demo.test'], 'penerima lain' => ['aud' => 'https://lain.uji'], 'alamat lain' => ['acs' => 'https://lain.uji/acs'], 'kedaluwarsa' => ['ttl' => -900], 'permintaan lain' => ['id' => '_tebakan'], 'penerbit lain' => ['issuer' => 'https://palsu.uji']] as $k => $bad) {
            $this->assertStringContainsString('sso=ditolak', $this->login($w, $bad)->headers->get('Location'), $k);
            $this->assertGuest();
        }
        $this->get($this->login($w, ['email' => 'x@gmail.com'])->headers->get('Location'))->assertRedirect('/masuk')->assertSessionHas('gagal');
        $this->assertGuest();
        $to = $this->login($w)->headers->get('Location');
        // Tautan selesai hanya berlaku di browser yang memulai.
        $relay = session('saml');
        $this->flushSession();
        $this->get($to)->assertRedirect('/masuk')->assertSessionHas('gagal');
        $this->assertGuest();
        $this->assertNotEmpty($relay);
        $this->get($this->login($w)->headers->get('Location'))->assertRedirect('/app');
        $u = User::where('email', 'baru@kopi.co.id')->first();
        $this->assertAuthenticatedAs($u);
        $this->assertSame('Orang Baru', $u->name);
        $this->get('/app')->assertOk();
    }
}
