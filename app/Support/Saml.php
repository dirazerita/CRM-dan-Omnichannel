<?php

namespace App\Support;

use App\Models\Workspace;
use OneLogin\Saml2\Auth;
use OneLogin\Saml2\Constants;
use OneLogin\Saml2\IdPMetadataParser;
use OneLogin\Saml2\Metadata;
use OneLogin\Saml2\Utils;
use RuntimeException;

/** Masuk lewat SAML 2.0. Pemeriksaan tanda tangan dan bentuk XML dikerjakan pustaka onelogin/php-saml. */
class Saml
{
    public function __construct(private Workspace $w) {}

    public static function ready(Workspace $w): bool
    {
        return $w->setting('sso.type') === 'saml' && (filled($w->setting('sso.saml_metadata')) || (filled($w->setting('sso.saml_entity')) && filled($w->setting('sso.saml_url')) && filled($w->setting('sso.saml_cert'))));
    }

    private function sp(): array
    {
        return ['entityId' => route('sso.meta', $this->w->slug), 'assertionConsumerService' => ['url' => route('sso.acs', $this->w->slug), 'binding' => Constants::BINDING_HTTP_POST], 'NameIDFormat' => Constants::NAMEID_EMAIL_ADDRESS];
    }

    private function idp(): array
    {
        if (filled($x = $this->w->setting('sso.saml_metadata'))) {
            try {
                $idp = IdPMetadataParser::parseXML((string) $x)['idp'] ?? [];
            } catch (\Throwable) {
                $idp = [];
            }
        } else {
            $idp = ['entityId' => trim((string) $this->w->setting('sso.saml_entity')), 'singleSignOnService' => ['url' => trim((string) $this->w->setting('sso.saml_url'))], 'x509cert' => Utils::formatCert((string) $this->w->setting('sso.saml_cert'), false)];
        }
        if (empty($idp['entityId']) || ! str_starts_with((string) ($idp['singleSignOnService']['url'] ?? ''), 'https://') || (empty($idp['x509cert']) && empty($idp['x509certMulti']))) {
            throw new RuntimeException('Pengaturan SAML belum lengkap. Isi alamat masuk (https), entity ID, dan sertifikat dari penyedia.');
        }

        return $idp;
    }

    private function auth(array $idp): Auth
    {
        return new Auth(['strict' => true, 'debug' => false, 'baseurl' => url('/'), 'sp' => $this->sp(), 'idp' => $idp, 'security' => [
            // Pustaka selalu menolak jawaban tanpa tanda tangan. SHA-1 ikut ditolak karena sudah lemah.
            'rejectDeprecatedAlgorithm' => true, 'signatureAlgorithm' => 'http://www.w3.org/2001/04/xmldsig-more#rsa-sha256', 'requestedAuthnContext' => false, 'wantNameId' => false,
        ]]);
    }

    public function metadata(): string
    {
        return Metadata::builder($this->sp());
    }

    /** @return array{0:string,1:string} alamat tujuan dan nomor permintaan */
    public function request(string $relay): array
    {
        $a = $this->auth($this->idp());

        return [$a->login($relay, [], false, false, true), (string) $a->getLastRequestID()];
    }

    /** @return array{email:string,name:?string} */
    public function read(string $response, string $requestId): array
    {
        $_POST['SAMLResponse'] = $response;
        // Alamat penerima diperiksa pustaka terhadap alamat aplikasi, juga saat server berada di belakang proxy.
        Utils::setBaseURL(url('/'));
        Utils::setSelfHost(parse_url(url('/'), PHP_URL_HOST).(($p = parse_url(url('/'), PHP_URL_PORT)) ? ':'.$p : ''));
        $_SERVER['REQUEST_URI'] = parse_url(route('sso.acs', $this->w->slug), PHP_URL_PATH);
        $a = $this->auth($this->idp());
        $a->processResponse($requestId);
        if ($a->getErrors() || ! $a->isAuthenticated()) {
            logger()->warning('SAML ditolak: '.implode(', ', $a->getErrors()).' '.$a->getLastErrorReason());
            throw new RuntimeException('Jawaban SAML ditolak. Periksa sertifikat, entity ID, alamat balasan (ACS), dan jam server.');
        }
        $at = array_change_key_case($a->getAttributes());
        $pick = function (array $keys) use ($at) {
            foreach ($keys as $k) {
                if (filled($at[$k][0] ?? null)) {
                    return trim((string) $at[$k][0]);
                }
            }

            return null;
        };
        $email = $pick(['email', 'mail', 'emailaddress', 'http://schemas.xmlsoap.org/ws/2005/05/identity/claims/emailaddress', 'urn:oid:0.9.2342.19200300.100.1.3']) ?? (string) $a->getNameId();
        $name = $pick(['displayname', 'name', 'http://schemas.microsoft.com/identity/claims/displayname', 'urn:oid:2.16.840.1.113730.3.1.241'])
            ?? trim(implode(' ', array_filter([$pick(['firstname', 'first_name', 'givenname', 'http://schemas.xmlsoap.org/ws/2005/05/identity/claims/givenname']), $pick(['lastname', 'last_name', 'surname', 'sn', 'http://schemas.xmlsoap.org/ws/2005/05/identity/claims/surname'])])));

        return ['email' => $email, 'name' => $name ?: null];
    }
}
