<?php
/**
 * config.example.php — Configuration complète MomoVerifier SDK
 * =============================================================
 *
 * Copier ce fichier → config.php (ou l'intégrer dans votre propre config)
 * et renseigner vos valeurs.
 *
 * Ce fichier n'est PAS chargé automatiquement.
 * Passer le tableau à : new MomoVerifier($config)
 *
 * Pour une intégration Laravel, vous pouvez retourner ce tableau depuis
 * config/momo_auth.php et l'injecter via config('momo_auth').
 */

return [

    // =========================================================================
    // OCR — Providers et priorités
    // =========================================================================
    //
    // Liste des providers à essayer dans l'ordre.
    // Si un provider n'a pas de clé API configurée, il est ignoré automatiquement.
    // Si le premier échoue, le suivant est essayé (fallback automatique).
    //
    // Providers disponibles : 'mistral' | 'ocr_space' | 'google_vision' | 'claude' | 'tesseract'
    //
    'ocr_providers' => ['mistral', 'ocr_space', 'google_vision', 'claude', 'tesseract'],

    // ── Mistral OCR ───────────────────────────────────────────────────────────
    // https://console.mistral.ai → API Keys
    'mistral_api_key'  => '',                               // ← Clé API Mistral
    'mistral_model'    => 'mistral-ocr-latest',
    'mistral_endpoint' => 'https://api.mistral.ai/v1/ocr',

    // ── OCR.space ─────────────────────────────────────────────────────────────
    // https://ocr.space/ocrapi → Free key : 'helloworld' (1 req/s, 25k/mois)
    'ocr_space_api_key'  => '',                             // ← Clé API OCR.space
    'ocr_space_language' => 'fre',                          // fre = français
    'ocr_space_endpoint' => 'https://api.ocr.space/parse/image',

    // ── Google Cloud Vision ───────────────────────────────────────────────────
    // https://console.cloud.google.com → Cloud Vision API → Credentials
    'google_vision_api_key'  => '',                         // ← Clé API Google Cloud
    'google_vision_endpoint' => 'https://vision.googleapis.com/v1/images:annotate',

    // ── Claude (Anthropic) ────────────────────────────────────────────────────
    // https://console.anthropic.com → API Keys
    // Haiku recommandé : rapide, économique, vision incluse
    'claude_api_key'  => '',                                // ← Clé API Anthropic
    'claude_model'    => 'claude-haiku-4-5-20251001',       // haiku = rapide + pas cher
    'claude_endpoint' => 'https://api.anthropic.com/v1/messages',

    // ── Tesseract OCR (moteur local, aucune API externe) ──────────────────────
    // Windows : télécharger l'installeur UB Mannheim (cocher "French")
    //           https://github.com/UB-Mannheim/tesseract/wiki
    // Linux   : apt install tesseract-ocr tesseract-ocr-fra
    'tesseract_bin'  => 'tesseract',   // Windows: 'C:\\Program Files\\Tesseract-OCR\\tesseract.exe'
    'tesseract_lang' => 'fra',         // Pack langue installé. Ex: 'fra', 'fra+eng'

    // =========================================================================
    // Compte Mobile Money destinataire (VOTRE compte qui reçoit les paiements)
    // =========================================================================

    // Nom complet tel qu'il apparaît dans les SMS Orange Money (MAJUSCULES)
    // Ex: 'FOADJO WAFO FERNAND' ou 'WAFO FERNAND'
    'account_owner_name' => '',

    // Numéro MTN MoMo — format 12 chiffres avec indicatif (+237 + 9 chiffres)
    // Ex: '237671234567'  (sans espaces, sans +)
    'account_phone_mtn' => '',

    // Numéro Orange Money — format 9 chiffres SANS indicatif
    // Ex: '693456789'  (commence par 6[5-9])
    'account_phone_orange' => '',

    // =========================================================================
    // Anti-rejeu — Derniers TXN IDs validés en base de données
    // =========================================================================
    // Ces valeurs doivent être chargées dynamiquement depuis votre BDD
    // pour détecter les tentatives de réutilisation d'un ancien reçu.

    // Dernier ID de transaction MTN validé (int, 11 chiffres)
    // 0 si aucun enregistrement en BDD
    'last_mtn_txn_id' => 0,

    // Dernier ID de transaction Orange validé (string, format PP260305.1200.B9876)
    // '' si aucun enregistrement en BDD
    'last_orange_txn_id' => '',

    // =========================================================================
    // Date de référence
    // =========================================================================
    // Laisser date() pour utiliser la date courante du serveur.
    // Surcharger pour les tests : '2026-03-28'
    'today_date' => date('Y-m-d'),

];
