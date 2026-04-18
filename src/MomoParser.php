<?php

namespace CleanMOMO;

/**
 * MomoParser — Parsing regex SMS Mobile Money Cameroun
 *
 * Opérateurs supportés : MTN MoMo (crédit + débit) et Orange Money.
 * Aucune dépendance framework.
 */
class MomoParser
{
    /**
     * Parse un texte SMS et retourne les champs structurés.
     *
     * @param  string $text  Texte brut du SMS (peut contenir du markdown OCR)
     * @return array
     */
    public function parse($text)
    {
        $clean = $this->_stripMarkdown($text);
        $clean = preg_replace('/\s+/', ' ', $clean);
        $clean = trim($clean);

        if (empty($clean)) {
            return $this->_unknown('Texte vide', $text);
        }

        // MTN — français
        if (preg_match('/Vous avez re[cç]u\s+[\d\s]+(?:XAF|FCFA)/ui', $clean)) {
            return $this->_parseMtnCredit($clean, $text);
        }
        if (preg_match('/Vous avez effectue avec succes le retrait/ui', $clean)) {
            return $this->_parseMtnDebit($clean, $text);
        }
        // MTN — anglais
        if (preg_match('/You have received\s+[\d\s,]+(?:XAF|FCFA)/ui', $clean)) {
            return $this->_parseMtnCreditEn($clean, $text);
        }
        if (preg_match('/You have transferred\s+[\d\s,]+(?:XAF|FCFA)/ui', $clean)) {
            return $this->_parseMtnDebitEn($clean, $text);
        }
        // Orange — paiement marchand
        if (preg_match('/Paiement de .+ r[eé]ussi par/ui', $clean)) {
            return $this->_parseOrangeMerchant($clean, $text);
        }
        // Orange — transfert P2P
        if (preg_match('/Transfert de .+? vers .+ r[eé]ussi/ui', $clean)) {
            return $this->_parseOrange($clean, $text);
        }

        return $this->_unknown('Opérateur non reconnu', $text);
    }

    // -------------------------------------------------------------------------
    // MTN
    // -------------------------------------------------------------------------

    private function _parseMtnCredit($text, $raw)
    {
        $r = $this->_base('MTN', 'credit', $raw);

        if (preg_match('/Vous avez re[cç]u\s+([\d\s]+)\s*(?:XAF|FCFA)/ui', $text, $m)) {
            $r['amount'] = (float)preg_replace('/\s+/', '', $m[1]);
        }
        if (preg_match('/\bde\s+(.+?)\s*\(\s*(\+?237[67]\d{8})\s*\)/ui', $text, $m)) {
            $r['sender_name']  = trim($m[1]);
            $r['sender_phone'] = preg_replace('/\s+/', '', $m[2]);
        }
        if (preg_match('/[àa]\s+(\d{2})[\/\-](\d{2})[\/\-](\d{4})\s+(\d{2}:\d{2}:\d{2})/ui', $text, $m)) {
            $r['datetime'] = "{$m[3]}-{$m[2]}-{$m[1]} {$m[4]}";
        }
        if (preg_match('/nouveau solde\s*:\s*([\d\s]+)\s*(?:XAF|FCFA)/ui', $text, $m)) {
            $r['new_balance'] = (float)preg_replace('/\s+/', '', $m[1]);
        }
        if (preg_match('/FRAIS\s*:\s*(?:FCFA)?\s*([\d\s]+)/ui', $text, $m)) {
            $r['fees'] = (float)preg_replace('/\s+/', '', $m[1]);
        }
        if (preg_match('/Financial\s+Transaction\s+Id\s*:\s*(\d{11})/ui', $text, $m)) {
            $r['txn_id'] = $m[1];
        }

        return $r;
    }

    /**
     * MTN MoMo — crédit anglais.
     * Ex : "You have received 5000 XAF from JEAN DUPONT (237671234567)
     *        from your mobile money account 69437568 at 2026-04-03 10:00:00
     *        FEES 0 FCFA. Your new balance: 12000 XAF.
     *        Financial Transaction Id: 12345678901."
     */
    private function _parseMtnCreditEn($text, $raw)
    {
        $r = $this->_base('MTN', 'credit', $raw);

        if (preg_match('/You have received\s+([\d\s,]+)\s*(?:XAF|FCFA)/ui', $text, $m)) {
            $r['amount'] = (float)preg_replace('/[\s,]+/', '', $m[1]);
        }
        if (preg_match('/received .+? from\s+(.+?)\s*\(\s*(\+?237[67]\d{8})\s*\)/ui', $text, $m)) {
            $r['sender_name']  = trim($m[1]);
            $r['sender_phone'] = preg_replace('/\s+/', '', $m[2]);
        }
        if (preg_match('/from your mobile money account\s+(\d+)/ui', $text, $m)) {
            if (empty($r['sender_phone'])) $r['sender_phone'] = trim($m[1]);
        }
        if (preg_match('/at\s+(\d{4}-\d{2}-\d{2}\s+\d{2}:\d{2}:\d{2})/ui', $text, $m)) {
            $r['datetime'] = trim($m[1]);
        }
        if (preg_match('/FEES\s+([\d\s,]+)\s*(?:XAF|FCFA)/ui', $text, $m)) {
            $r['fees'] = (float)preg_replace('/[\s,]+/', '', $m[1]);
        }
        if (preg_match('/Your new balance\s*:\s*([\d\s,]+)\s*(?:XAF|FCFA)/ui', $text, $m)) {
            $r['new_balance'] = (float)preg_replace('/[\s,]+/', '', $m[1]);
        }
        if (preg_match('/Financial\s+Transaction\s+Id\s*:\s*(\d{11})/ui', $text, $m)) {
            $r['txn_id'] = $m[1];
        }

        return $r;
    }

    /**
     * MTN MoMo — débit anglais.
     * Ex : "You have transferred 3100 XAF to LOUIS FERNAND FOADJO WAFO (237679903426)
     *        from your mobile money account 69437568 at 2026-03-31 15:50:24
     *        FEES 10 FCFA. Your new balance: 1357 XAF.
     *        Financial Transaction Id: 16513804928."
     */
    private function _parseMtnDebitEn($text, $raw)
    {
        $r = $this->_base('MTN', 'debit', $raw);

        if (preg_match('/You have transferred\s+([\d\s,]+)\s*(?:XAF|FCFA)/ui', $text, $m)) {
            $r['amount'] = (float)preg_replace('/[\s,]+/', '', $m[1]);
        }
        if (preg_match('/transferred .+? to\s+(.+?)\s*\(\s*(\+?237[67]\d{8})\s*\)/ui', $text, $m)) {
            $r['receiver_name']  = trim($m[1]);
            $r['receiver_phone'] = preg_replace('/\s+/', '', $m[2]);
        }
        if (preg_match('/from your mobile money account\s+(\d+)/ui', $text, $m)) {
            $r['sender_phone'] = trim($m[1]);
        }
        if (preg_match('/at\s+(\d{4}-\d{2}-\d{2}\s+\d{2}:\d{2}:\d{2})/ui', $text, $m)) {
            $r['datetime'] = trim($m[1]);
        }
        if (preg_match('/FEES\s+([\d\s,]+)\s*(?:XAF|FCFA)/ui', $text, $m)) {
            $r['fees'] = (float)preg_replace('/[\s,]+/', '', $m[1]);
        }
        if (preg_match('/Your new balance\s*:\s*([\d\s,]+)\s*(?:XAF|FCFA)/ui', $text, $m)) {
            $r['new_balance'] = (float)preg_replace('/[\s,]+/', '', $m[1]);
        }
        if (preg_match('/Financial\s+Transaction\s+Id\s*:\s*(\d{11})/ui', $text, $m)) {
            $r['txn_id'] = $m[1];
        }

        return $r;
    }

    private function _parseMtnDebit($text, $raw)
    {
        $r = $this->_base('MTN', 'debit', $raw);

        if (preg_match('/retrait de\s+([\d\s]+)\s*FCFA/ui', $text, $m)) {
            $r['amount'] = (float)preg_replace('/\s+/', '', $m[1]);
        }
        if (preg_match('/chez\s+(.+?)\s+le\s+\d/ui', $text, $m)) {
            $r['agent_name'] = trim($m[1]);
        }
        if (preg_match('/le\s+(\d{2})[\/\-](\d{2})[\/\-](\d{4})\s+[àa]\s+(\d{2}:\d{2}:\d{2})/ui', $text, $m)) {
            $r['datetime'] = "{$m[3]}-{$m[2]}-{$m[1]} {$m[4]}";
        }
        if (preg_match('/nouveau solde est de\s*:\s*([\d\s]+)/ui', $text, $m)) {
            $r['new_balance'] = (float)preg_replace('/\s+/', '', $m[1]);
        }
        if (preg_match('/Transaction\s+Id\s*:\s*(\d{11})/ui', $text, $m)) {
            $r['txn_id'] = $m[1];
        }

        return $r;
    }

    // -------------------------------------------------------------------------
    // Orange
    // -------------------------------------------------------------------------

    /**
     * Parse un SMS Orange Money de type "Paiement marchand".
     * Ex : "Paiement de CLEANDEV AGENCY reussi par 696010764 (Yannick Ngalle) NGALLE NGOA.
     *        ID transaction:MP260402.1736.C65444, Montant:7000 FCFA. Solde: XXXX FCFA."
     */
    private function _parseOrangeMerchant($text, $raw)
    {
        $r = $this->_base('ORANGE', 'credit', $raw);

        if (preg_match('/Paiement de\s+(.+?)\s+r[eé]ussi/ui', $text, $m)) {
            $r['receiver_name'] = trim($m[1]);
        }

        if (preg_match('/reussi par\s+(\d+)\s+\((.+?)\)/ui', $text, $m)) {
            $r['sender_phone'] = trim($m[1]);
            $r['sender_name']  = trim($m[2]);
        }

        if (preg_match('/ID\s+transaction\s*[:\s]+([A-Z]{2}\d{6}\.\d{4}\.[A-Z]\d+)/ui', $text, $m)) {
            $r['txn_id'] = strtoupper(trim($m[1]));
            if (preg_match('/^[A-Z]{2}(\d{2})(\d{2})(\d{2})\.(\d{2})(\d{2})\./i', $r['txn_id'], $dm)) {
                $r['datetime'] = '20' . $dm[1] . '-' . $dm[2] . '-' . $dm[3] . ' ' . $dm[4] . ':' . $dm[5] . ':00';
            }
        }

        if (preg_match('/Montant\s*[:\s]+([\d\s,\.]+)\s*(?:XAF|FCFA)/ui', $text, $m)) {
            $r['amount'] = $this->_f($m[1]);
        }

        if (preg_match('/Solde\s*[:\s]+([\d\s,\.]+)\s*(?:XAF|FCFA)/ui', $text, $m)) {
            $r['new_balance'] = $this->_f($m[1]);
        }

        return $r;
    }

    private function _parseOrange($text, $raw)
    {
        $r   = $this->_base('ORANGE', 'unknown', $raw);
        $pat = '6[5-9]\d{7}';

        if (preg_match(
            '/Transfert de\s+(' . $pat . ')\s+(.+?)\s+vers\s+(' . $pat . ')\s+(.+?)\s+r[eé]ussi/ui',
            $text, $m
        )) {
            $r['sender_phone']   = $m[1];
            $r['sender_name']    = trim($m[2]);
            $r['receiver_phone'] = $m[3];
            $r['receiver_name']  = trim($m[4]);
        }

        if (preg_match('/ID\s+transaction\s*:\s*([A-Z]{2}\d{6}\.\d{4}\.[A-Z]\d+)/ui', $text, $m)) {
            $r['txn_id'] = strtoupper(trim($m[1]));
            if (preg_match('/^[A-Z]{2}(\d{2})(\d{2})(\d{2})\.(\d{2})(\d{2})\./i', $r['txn_id'], $dm)) {
                $r['datetime'] = '20' . $dm[1] . '-' . $dm[2] . '-' . $dm[3] . ' ' . $dm[4] . ':' . $dm[5] . ':00';
            }
        }
        if (preg_match('/Montant\s+Transaction\s*:\s*([\d\s,\.]+)\s*FCFA/ui', $text, $m)) {
            $r['amount'] = $this->_f($m[1]);
        }
        if (preg_match('/Frais\s*:\s*([\d\s,\.]+)\s*FCFA/ui', $text, $m)) {
            $r['fees'] = $this->_f($m[1]);
        }
        if (preg_match('/Commission\s*:\s*([\d\s,\.]+)\s*FCFA/ui', $text, $m)) {
            $r['commission'] = $this->_f($m[1]);
        }
        if (preg_match('/Montant\s+Net\s*:\s*([\d\s,\.]+)\s*FCFA/ui', $text, $m)) {
            $r['net_amount'] = $this->_f($m[1]);
        }
        if (preg_match('/Nouveau\s+Solde\s*:\s*([\d\s,\.]+)\s*FCFA/ui', $text, $m)) {
            $r['new_balance'] = $this->_f($m[1]);
        }

        return $r;
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    private function _base($operator, $txn_type, $raw)
    {
        return [
            'operator'       => $operator,
            'txn_type'       => $txn_type,
            'txn_id'         => null,
            'amount'         => null,
            'fees'           => null,
            'commission'     => null,
            'net_amount'     => null,
            'sender_name'    => null,
            'sender_phone'   => null,
            'receiver_name'  => null,
            'receiver_phone' => null,
            'agent_name'     => null,
            'datetime'       => null,
            'new_balance'    => null,
            'raw_text'       => $raw,
            'error'          => null,
        ];
    }

    private function _unknown($reason, $raw)
    {
        $r = $this->_base('UNKNOWN', 'unknown', $raw);
        $r['error'] = $reason;
        return $r;
    }

    private function _stripMarkdown($text)
    {
        $text = preg_replace('/#{1,6}\s*/u', '', $text);
        $text = preg_replace('/\*{1,2}([^*]+)\*{1,2}/u', '$1', $text);
        $text = preg_replace('/`([^`]+)`/u', '$1', $text);
        $text = preg_replace('/\[([^\]]+)\]\([^\)]+\)/u', '$1', $text);
        return $text;
    }

    private function _f($str)
    {
        return (float)str_replace(',', '.', preg_replace('/\s+/', '', $str));
    }
}
