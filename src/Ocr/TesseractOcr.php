<?php

namespace CleanMOMO\Ocr;

/**
 * TesseractOcr — Provider OCR via Tesseract (moteur local, aucune API externe).
 *
 * Appelle le binaire Tesseract installé sur le serveur via exec().
 * Avantage : gratuit, fonctionne hors ligne, aucune clé API.
 * Inconvénient : qualité inférieure à Mistral/Claude sur les reçus photographiés.
 *
 * ── Installation ──────────────────────────────────────────────────────────────
 *
 *   Windows : télécharger l'installeur UB Mannheim et cocher "French"
 *             https://github.com/UB-Mannheim/tesseract/wiki
 *
 *   Linux   : apt install tesseract-ocr tesseract-ocr-fra
 *
 * ── Config attendue ───────────────────────────────────────────────────────────
 *
 *   tesseract_bin   string  Chemin vers le binaire tesseract
 *                           Défaut Windows : 'C:\Program Files\Tesseract-OCR\tesseract.exe'
 *                           Défaut Linux   : 'tesseract'  (si dans le PATH)
 *   tesseract_lang  string  Code langue Tesseract. Défaut : 'fra'
 *                           Doit correspondre à un fichier .traineddata installé.
 *                           Exemples : 'fra', 'fra+eng', 'eng'
 */
class TesseractOcr extends AbstractOcr
{
    public function getName(): string { return 'tesseract'; }

    public function isConfigured(): bool
    {
        $bin = $this->_bin();
        // Sur Windows le binaire a un chemin explicite — vérifier son existence
        if (DIRECTORY_SEPARATOR === '\\') {
            return file_exists($bin);
        }
        // Sur Linux/Mac : vérifier que la commande est accessible
        $out = shell_exec('which ' . escapeshellarg($bin) . ' 2>/dev/null');
        return !empty(trim((string)$out));
    }

    public function extractFromFile(string $image_path)
    {
        if (!file_exists($image_path) || !is_readable($image_path)) {
            return false;
        }

        // Fichier de sortie temporaire (Tesseract ajoute .txt automatiquement)
        $tmp_base = sys_get_temp_dir() . '/momo_tess_' . md5($image_path . microtime());
        $tmp_txt  = $tmp_base . '.txt';

        $bin  = escapeshellarg($this->_bin());
        $img  = escapeshellarg($image_path);
        $out  = escapeshellarg($tmp_base);
        $lang = escapeshellarg($this->_lang());

        // Tesseract : tesseract <image> <output_base> -l <lang> --psm 6
        // --psm 6 = bloc de texte uniforme (adapté aux reçus)
        $cmd = "{$bin} {$img} {$out} -l {$lang} --psm 6 2>/dev/null";
        if (DIRECTORY_SEPARATOR === '\\') {
            $cmd = "{$bin} {$img} {$out} -l {$lang} --psm 6 2>NUL";
        }

        exec($cmd, $output, $return_code);

        if ($return_code !== 0 || !file_exists($tmp_txt)) {
            @unlink($tmp_txt);
            return false;
        }

        $text = file_get_contents($tmp_txt);
        @unlink($tmp_txt);

        return ($text !== false && trim($text) !== '') ? (string)$text : false;
    }

    // -------------------------------------------------------------------------

    private function _bin(): string
    {
        if (!empty($this->config['tesseract_bin'])) {
            return $this->config['tesseract_bin'];
        }
        return DIRECTORY_SEPARATOR === '\\'
            ? 'C:\\Program Files\\Tesseract-OCR\\tesseract.exe'
            : 'tesseract';
    }

    private function _lang(): string
    {
        return $this->config['tesseract_lang'] ?? 'fra';
    }
}
