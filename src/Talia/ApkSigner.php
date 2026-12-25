<?php
declare(strict_types=1);
namespace Talixio;

/**
 * Signs Talia's Android APK on the assistant's own server (1.133.0): the owner has no key to make or keep. The key is made
 * once (RSA 3072, a self-signed certificate for 30 years) and kept in the data folder, so it is backed up with the rest;
 * each version is signed with it, so Android installs it over the one before. The signature is the JAR one (v1), which
 * Android accepts for apps that target Android 10 (targetSdk 29, as the app does); no Android tool is needed here.
 */
final class ApkSigner
{
    /** The assistant's address in the app it serves (1.265.0), read by android's AssistantAddress: nothing to type. */
    public const ADDRESS = 'assets/assistant.txt';

    /** Entries that are the signature itself, never digested. */
    private const SIGNATURE = '#^META-INF/(?:MANIFEST\.MF|[^/]+\.(?:SF|RSA|DSA|EC))$#i';

    public function __construct(private string $dir) {}

    private function keyPath(): string { return $this->dir . '/talia-key.pem'; }
    private function certPath(): string { return $this->dir . '/talia-cert.pem'; }

    /** The key and certificate, made the first time. */
    public function key(): array
    {
        if (!is_file($this->keyPath()) || !is_file($this->certPath())) {
            @mkdir($this->dir, 0700, true);
            $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 3072]) ?: throw new \RuntimeException('Could not make the signing key.');
            $dn = ['countryName' => 'FR', 'commonName' => 'Talia for Android', 'organizationName' => 'Talixio'];
            $csr = openssl_csr_new($dn, $key, ['digest_alg' => 'sha256']) ?: throw new \RuntimeException('Could not make the certificate.');
            $cert = openssl_csr_sign($csr, null, $key, 10950, ['digest_alg' => 'sha256'], random_int(1, PHP_INT_MAX)) ?: throw new \RuntimeException('Could not make the certificate.');
            openssl_pkey_export($key, $pem);
            openssl_x509_export($cert, $crt);
            // No umask(): a threaded server shares it between requests. The file is made empty, closed to others,
            // and only then gets the key.
            $tmp = $this->keyPath() . '.tmp';
            @unlink($tmp);
            touch($tmp);
            chmod($tmp, 0600);
            file_put_contents($tmp, $pem);
            rename($tmp, $this->keyPath());
            file_put_contents($this->certPath(), $crt);
        }
        return [(string)file_get_contents($this->keyPath()), (string)file_get_contents($this->certPath())];
    }

    /** The certificate's SHA-256 fingerprint (what Android compares between versions). */
    public function fingerprint(): string
    {
        [, $crt] = $this->key();
        return (string)openssl_x509_fingerprint($crt, 'sha256');
    }

    /** A manifest attribute line, wrapped at 72 bytes as the JAR format wants (continuation lines start with a space). */
    private static function line(string $s): string
    {
        $out = ''; $first = true;
        while ($s !== '') {
            $n = $first ? 70 : 69; // 72 with CRLF; a continuation spends one on its leading space
            $out .= ($first ? '' : ' ') . substr($s, 0, $n) . "\r\n";
            $s = (string)substr($s, $n); $first = false;
        }
        return $out;
    }

    /** Signs $apk in place (an unsigned APK, or one whose earlier JAR signature is replaced), $address written in it when given. */
    public function sign(string $apk, string $address = ''): void
    {
        [$pem, $crt] = $this->key();
        $zip = new \ZipArchive();
        if ($zip->open($apk) !== true) throw new \RuntimeException('Not an APK.');
        if ($zip->locateName('AndroidManifest.xml') === false) { $zip->close(); throw new \RuntimeException('Not an APK.'); }
        $names = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $n = (string)$zip->getNameIndex($i);
            if (preg_match(self::SIGNATURE, $n) || $n === self::ADDRESS) { $zip->deleteIndex($i); continue; }
            if (!str_ends_with($n, '/')) $names[] = $n;
        }
        if ($address !== '') $names[] = self::ADDRESS;
        $read = fn(string $n): string|false => $n === self::ADDRESS ? $address : $zip->getFromName($n);
        $manifest = self::line('Manifest-Version: 1.0') . self::line('Created-By: Talixio') . "\r\n";
        $sf = '';
        foreach ($names as $n) {
            $data = $read($n);
            if ($data === false) throw new \RuntimeException("Could not read $n.");
            $section = self::line("Name: $n") . self::line('SHA-256-Digest: ' . base64_encode(hash('sha256', $data, true))) . "\r\n";
            $manifest .= $section;
            $sf .= self::line("Name: $n") . self::line('SHA-256-Digest: ' . base64_encode(hash('sha256', $section, true))) . "\r\n";
        }
        $head = self::line('Manifest-Version: 1.0') . self::line('Created-By: Talixio') . "\r\n";
        $sf = self::line('Signature-Version: 1.0') . self::line('Created-By: Talixio')
            . self::line('SHA-256-Digest-Manifest: ' . base64_encode(hash('sha256', $manifest, true)))
            . self::line('SHA-256-Digest-Manifest-Main-Attributes: ' . base64_encode(hash('sha256', $head, true))) . "\r\n" . $sf;
        $tmp = tempnam(sys_get_temp_dir(), 'talia-sf');
        $out = tempnam(sys_get_temp_dir(), 'talia-sig');
        try {
            file_put_contents($tmp, $sf);
            if (!openssl_cms_sign($tmp, $out, $crt, $pem, null, OPENSSL_CMS_BINARY | OPENSSL_CMS_DETACHED | OPENSSL_CMS_NOATTR, OPENSSL_ENCODING_DER))
                throw new \RuntimeException('Could not sign: ' . openssl_error_string());
            $sig = (string)file_get_contents($out);
        } finally { @unlink($tmp); @unlink($out); }
        // written anew with the signature first (readers that stream the file, as JarInputStream, look for it there); each
        // entry keeps its compression (resources.arsc stays stored)
        $new = $apk . '.signing';
        $w = new \ZipArchive();
        if ($w->open($new, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) throw new \RuntimeException('Could not write the signed APK.');
        foreach (['META-INF/MANIFEST.MF' => $manifest, 'META-INF/TALIA.SF' => $sf, 'META-INF/TALIA.RSA' => $sig] as $n => $data) $w->addFromString($n, $data);
        foreach ($names as $n) {
            $w->addFromString($n, (string)$read($n));
            $w->setCompressionName($n, (int)($zip->statName($n)['comp_method'] ?? \ZipArchive::CM_DEFLATE) === \ZipArchive::CM_STORE ? \ZipArchive::CM_STORE : \ZipArchive::CM_DEFLATE);
        }
        $zip->close();
        if (!$w->close() || !rename($new, $apk)) { @unlink($new); throw new \RuntimeException('Could not write the signed APK.'); }
    }
}
