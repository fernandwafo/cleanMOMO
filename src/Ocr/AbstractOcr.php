<?php

namespace CleanMOMO\Ocr;

/**
 * AbstractOcr — Classe de base pour les providers OCR.
 *
 * Fournit les helpers partagés : HTTP POST (cURL / stream), détection MIME.
 * Compatible PHP ≥ 7.4. Aucune dépendance framework.
 */
abstract class AbstractOcr implements OcrInterface
{
    /** @var array Config globale passée au constructeur */
    protected $config;

    /** @var int Timeout HTTP en secondes */
    protected $timeout = 60;

    public function __construct(array $config)
    {
        $this->config = $config;
    }

    // -------------------------------------------------------------------------
    // Helpers HTTP
    // -------------------------------------------------------------------------

    /**
     * HTTP POST — cURL en priorité, stream_context en fallback.
     *
     * @param  string   $url
     * @param  string   $body     Corps de la requête (JSON ou form-encoded)
     * @param  string[] $headers  Tableau de chaînes "Nom: Valeur"
     * @return string|false
     */
    protected function httpPost(string $url, string $body, array $headers)
    {
        return function_exists('curl_init')
            ? $this->_curlPost($url, $body, $headers)
            : $this->_streamPost($url, $body, $headers);
    }

    private function _curlPost(string $url, string $body, array $headers)
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $body,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => $this->timeout,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        $result = curl_exec($ch);
        $err    = curl_error($ch);
        curl_close($ch);
        return $err ? false : $result;
    }

    private function _streamPost(string $url, string $body, array $headers)
    {
        $ctx = stream_context_create([
            'http' => [
                'method'  => 'POST',
                'header'  => implode("\r\n", $headers),
                'content' => $body,
                'timeout' => $this->timeout,
            ],
            'ssl'  => ['verify_peer' => true],
        ]);
        return @file_get_contents($url, false, $ctx);
    }

    // -------------------------------------------------------------------------
    // Helpers MIME
    // -------------------------------------------------------------------------

    /**
     * Détecte le type MIME d'une image depuis son extension ou finfo.
     *
     * @return string|false  Ex: 'image/jpeg', ou false si non supporté
     */
    protected function detectMime(string $path)
    {
        static $map = [
            'jpg'  => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png'  => 'image/png',
            'gif'  => 'image/gif',
            'webp' => 'image/webp',
        ];

        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if (isset($map[$ext])) {
            return $map[$ext];
        }

        if (function_exists('finfo_open')) {
            $fi   = finfo_open(FILEINFO_MIME_TYPE);
            $mime = finfo_file($fi, $path);
            finfo_close($fi);
            if (in_array($mime, $map, true)) {
                return $mime;
            }
        }

        return false;
    }

    /**
     * Retourne le contenu base64 d'un fichier image avec son data-URI MIME.
     *
     * @return array|false  ['mime' => '...', 'base64' => '...', 'data_uri' => '...']
     */
    protected function imageToBase64(string $path)
    {
        if (!file_exists($path) || !is_readable($path)) {
            return false;
        }
        $mime = $this->detectMime($path);
        if (!$mime) {
            return false;
        }
        $b64 = base64_encode(file_get_contents($path));
        return [
            'mime'     => $mime,
            'base64'   => $b64,
            'data_uri' => "data:{$mime};base64,{$b64}",
        ];
    }
}
