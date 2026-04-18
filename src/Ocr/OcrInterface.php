<?php

namespace CleanMOMO\Ocr;

/**
 * OcrInterface — Contrat commun pour tous les providers OCR.
 *
 * Chaque provider doit :
 *   - savoir si ses credentials sont configurés (isConfigured)
 *   - extraire le texte d'une image (extractFromFile)
 *
 * Compatible PHP ≥ 7.4. Aucune dépendance framework.
 */
interface OcrInterface
{
    /**
     * Identifiant court du provider (ex: 'mistral', 'ocr_space').
     */
    public function getName(): string;

    /**
     * Vrai si les credentials nécessaires sont présents dans la config.
     */
    public function isConfigured(): bool;

    /**
     * Extrait le texte brut d'une image.
     *
     * @param  string $image_path  Chemin absolu vers l'image (JPEG/PNG/WEBP/GIF)
     * @return string|false        Texte extrait, ou false en cas d'erreur / résultat vide
     */
    public function extractFromFile(string $image_path);
}
