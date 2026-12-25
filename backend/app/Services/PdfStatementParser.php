<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Transaction;
use Illuminate\Support\Facades\Process;

/**
 * Parseur de relevés bancaires PDF — v2 « par coordonnées ».
 *
 * pdftotext -bbox-layout fournit la position x/y de chaque mot : c'est ce qui permet
 * de distinguer la colonne DÉBIT de la colonne CRÉDIT dans les relevés français sans
 * signe (format Crédit Agricole notamment), information que le texte brut perd.
 * Règles éprouvées sur relevé réel (totaux 8 152,48 € / 6 075,85 €) :
 *  - en-tête « Débit » + « Crédit » sur la même ligne → séparateur des colonnes ;
 *  - montants à milliers éclatés (« 1 200,00 » → « 1 » + « 200,00 ») fusionnés ;
 *  - libellé sur plusieurs lignes : une transaction démarre par une date en tête de
 *    ligne et regroupe les lignes suivantes jusqu'à la prochaine date (modèle blocs) ;
 *  - lignes de synthèse (totaux/soldes/taux/%/garanties) exclues ;
 *  - chaque opération reçoit un sens ('income'/'expense') exploité par decide().
 */
class PdfStatementParser
{
    private const AMT_RE = '/^([+-])?\s*(\d[\d.,]*,\d{2})$/';

    private const DATE_RE = '/^\d{1,2}[.\/-]\d{1,2}(?:[.\/-]\d{4})?$/';

    private const SKIP_RE = '/(total des op|solde|cumul des frais|taux d|intérêt|usure|page\s*\d|%|garantie|dépôts|information des|synthese)/i';

    private const DEBIT_WORDS = '/(prlv|prelevement|prélévement|carte |carte$|dab|retrait|cheque|chèque|cotis|abonnement|frais|echeance|échéance|assurance|impot|impôt)/i';

    private const SUGGESTIONS = [
        'carrefour' => 'aliment', 'leclerc' => 'aliment', 'intermarche' => 'aliment', 'auchan' => 'aliment',
        'monoprix' => 'aliment', 'lidl' => 'aliment', 'courses' => 'aliment', 'boulangerie' => 'aliment',
        'primeur' => 'aliment', 'supermarket' => 'aliment',
        'sosh' => 'telecom', 'free mobile' => 'telecom', 'orange' => 'telecom', 'bouygues' => 'telecom',
        'abonnements' => 'abonnement',
        'essence' => 'carburant', 'totalenergies' => 'carburant',
        'pharmacie' => 'sante', 'docteur' => 'sante', 'mutuelle' => 'sante', 'cpam' => 'sante',
        'loyer' => 'logement', 'edf' => 'energie', 'gdf' => 'energie', 'electricite' => 'energie',
        'emprunt' => 'credit', 'pret' => 'credit',
    ];

    /** Extraction du texte structuré (mots + coordonnées) via pdftotext -bbox-layout. */
    public function extractText(string $absolutePath): string
    {
        $result = Process::run(['pdftotext', '-bbox-layout', $absolutePath, '-']);

        if ($result->failed()) {
            throw new \RuntimeException('Extraction PDF impossible (binaire manquant ou fichier illisible) : ' . mb_substr(trim($result->errorOutput()), 0, 160));
        }

        $xml = trim($result->output());

        if ($xml === '' || ! str_contains($xml, '<word')) {
            throw new \RuntimeException('PDF sans texte extractible (scan ? OCR non disponible en v2).');
        }

        return $xml;
    }

    /**
     * Analyse du relevé : construction des transactions (date, libellé, montant signé,
     * sens, déduplication) ligne par ligne selon le modèle de blocs.
     */
    public function parse(string $xml, string $householdId): array
    {
        $year = $this->inferYear($xml);
        $items = [];
        $skipped = 0;
        $seenKeys = [];
        $row = 0;
        $globalSep = null;

        // Paires date|montant des transactions déjà saisies (anti-doublon §21-5).
        // date peut arriver en Carbon ou en string brute selon le cast → on découpe en substr。
        $existingPairs = Transaction::where('household_id', $householdId)
            ->get(['date', 'amount'])
            ->map(fn ($t) => substr((string) ($t->date ?? ''), 0, 10) . '|' . sprintf('%.2f', abs((float) $t->amount)))
            ->all();

        // Catégories du foyer pour la suggestion automatique.
        $catNorm = [];
        foreach (Category::where('household_id', $householdId)->get(['id', 'name']) as $c) {
            $catNorm[mb_strtolower(trim($this->noAccents((string) $c->name)))] = (string) $c->id;
        }

        foreach ($this->pages($xml) as $words) {
            $lines = $this->lines($words);

            if ($globalSep === null) {
                $globalSep = $this->detectSeparator($lines);
            }

            $block = null;

            foreach ($lines as $line) {
                $text = $this->joinWords($line);

                // Début de transaction : on cherche une date parmi les premiers mots, pas
                // uniquement le premier — des fragments parasites (codes d'adresse, glyphes,
                // en-têtes résiduels) peuvent se greffer en tête de ligne sans que la
                // transaction pour autant ne cesse d'en être une.
                $dateTok = null;
                foreach (array_slice($line, 0, 3) as $w) {
                    if (preg_match(self::DATE_RE, trim((string) $w['t'])) === 1) {
                        $dateTok = trim((string) $w['t']);
                        break;
                    }
                }
                $firstTok = (string) ($line[0]['t'] ?? '');
                $isDateStart = $dateTok !== null;

                // Les lignes de synthèse ne sont jamais des transactions ; en revanche une
                // ligne qui commence par une date est toujours conservée (ex. « Ech Prêt …
                // Intérêts » ne doit pas être mangée par le mot-clé « intérêt »).
                if (! $isDateStart && preg_match(self::SKIP_RE, $text)) {
                    $skipped++;
                    continue;
                }

                if ($isDateStart) {
                    $item = $this->finalizeBlock($block, $year, $existingPairs, $seenKeys, $catNorm, $globalSep);
                    if ($item !== null) {
                        $items[] = $item + ['row_index' => ++$row];
                    } elseif ($block !== null && empty($block['amounts'])) {
                        $skipped++;
                    }

                    $block = ['date' => $dateTok ?? $firstTok, 'amounts' => [], 'textParts' => [], 'rawLines' => []];
                    $this->absorbLine($block, $line, $text, $globalSep);

                } elseif ($block !== null) {
                    // Ligne de continuation (libellé replié ou montant sur sa propre ligne).
                    $this->absorbLine($block, $line, $text, $globalSep);

                } else {
                    $skipped++;
                }
            }

            // Fin de page : on clôt le bloc éventuellement ouvert (les transactions ne
            // traversent pas les pages dans les mises en page bancaires courantes).
            $item = $this->finalizeBlock($block, $year, $existingPairs, $seenKeys, $catNorm, $globalSep);
            if ($item !== null) {
                $items[] = $item + ['row_index' => ++$row];
            }
        }

        return ['items' => $items, 'skipped_lines' => $skipped];
    }

    /** Récupère montants et texte d'une ligne dans le bloc courant. */
    private function absorbLine(array &$block, array $line, string $text, ?float $sep): void
    {
        $toks = $this->extractAmounts($line, $sep);

        foreach ($toks as $t) {
            $block['amounts'][] = $t;
        }

        $clean = $text;
        foreach ($toks as $t) {
            $compact = preg_replace('/\s+/u', '', (string) $t['raw']) ?? '';
            $clean = str_replace((string) $t['raw'], ' ', $clean);
            if ($compact !== '') {
                $clean = str_replace($compact, ' ', $clean);
            }
        }

        $block['rawLines'][] = mb_substr(trim(preg_replace('/\s+/u', ' ', $text) ?? ''), 0, 400);

        $words = preg_split('/\s+/u', trim($clean)) ?: [];

        // Retirer au maximum deux dates en tête (date d'opération + date de valeur).
        for ($k = 0; $k < 2 && $words; $k++) {
            if (preg_match(self::DATE_RE, (string) $words[0])) {
                array_shift($words);
            } else {
                break;
            }
        }

        $joined = $this->stripNoise(implode(' ', $words));

        if ($joined !== '') {
            $block['textParts'][] = $joined;
        }
    }

    /** Finalisation d'un bloc : date valide + montant lisible → opération à valider. */
    private function finalizeBlock(?array $block, int $year, array $existingPairs, array &$seenKeys, array $catNorm, ?float $sep): ?array
    {
        if ($block === null) {
            return null;
        }

        $d = (string) ($block['date'] ?? '');
        if (! preg_match('/^(\d{1,2})[.\/-](\d{1,2})(?:[.\/-](\d{2,4}))?$/', $d, $m)) {
            return null;
        }

        $day = (int) $m[1];
        $month = (int) $m[2];
        $y = ! empty($m[3]) ? (int) $m[3] : $year;
        if ($y < 100) {
            $y += ($y < 70) ? 2000 : 1900;
        }
        if (! checkdate($month, $day, $y)) {
            return null;
        }

        $t = $block['amounts'][0] ?? null;
        if ($t === null) {
            return null;
        }

        // Sens : signe explicite > position de colonne (Débit/Crédit) > mots-clés.
        $desc = $this->blockText($block);

        if (($t['sign'] ?? null) === -1) {
            $direction = 'expense';
        } elseif (($t['sign'] ?? null) === 1) {
            $direction = 'income';
        } elseif ($sep !== null) {
            $direction = ((float) $t['cx'] < (float) $sep) ? 'expense' : 'income';
        } else {
            $direction = preg_match(self::DEBIT_WORDS, $desc) ? 'expense' : 'income';
        }

        $amount = $direction === 'expense' ? -abs((float) $t['abs']) : abs((float) $t['abs']);
        $dateStr = sprintf('%04d-%02d-%02d', $y, $month, $day);

        if ($desc === '') {
            $desc = 'Opération bancaire';
        }

        $key = hash('sha256', $dateStr . '|' . sprintf('%.2f', abs($amount)) . '|' . mb_strtolower($desc));
        $pairKey = $dateStr . '|' . sprintf('%.2f', abs($amount));

        $isDup = isset($seenKeys[$key]) || in_array($pairKey, $existingPairs, true);
        $seenKeys[$key] = true;

        return [
            'raw_line' => implode(' ', $block['rawLines']) ?: mb_substr($desc, 0, 400),
            'parsed_date' => $dateStr,
            'description' => mb_substr($desc, 0, 240),
            'amount' => round($amount, 4),
            'balance' => null,
            'dedupe_key' => $key,
            'is_duplicate' => $isDup,
            'direction' => $direction,
            'suggested_category_id' => $this->suggestCategory($desc, $catNorm),
        ];
    }

    /** Découpe le XML en pages de mots (coordonnées + texte décodé). */
    private function pages(string $xml): array
    {
        preg_match_all('/<page\b[^>]*>(.*?)<\/page>/su', $xml, $m);

        $out = [];
        foreach ($m[1] as $chunk) {
            preg_match_all('/<word xMin="([\d.]+)" yMin="([\d.]+)" xMax="([\d.]+)" yMax="([\d.]+)">(.*?)<\/word>/su', $chunk, $wm);

            $words = [];
            foreach ($wm[0] as $k => $_full) {
                $t = trim(html_entity_decode((string) $wm[5][$k], ENT_QUOTES | ENT_XML1, 'UTF-8'));

                // Glyphes décoratifs du relevé CA (¨, þ, puces…) : aucun caractère alphanumérique,
                // sauf signe standalone → on les écarte pour ne pas fausser l'ancre des lignes.
                if ($t !== '' && ! preg_match('/[A-Za-z0-9]/u', $t) && ! in_array($t, ['-', '+'], true)) {
                    continue;
                }

                $words[] = [
                    't' => $t,
                    'x0' => (float) $wm[1][$k],
                    'y0' => (float) $wm[2][$k],
                    'x1' => (float) $wm[3][$k],
                    'y1' => (float) $wm[4][$k],
                ];
            }

            if ($words !== []) {
                $out[] = $words;
            }
        }

        return $out;
    }

    /** Regroupe les mots en lignes visuelles (tolérance verticale : 2,5 pt). */
    private function lines(array $words): array
    {
        usort($words, function ($a, $b) {
            if (abs((float) $a['y0'] - (float) $b['y0']) > 1e-9) {
                return ((float) $a['y0']) <=> ((float) $b['y0']);
            }
            return ((float) $a['x0']) <=> ((float) $b['x0']);
        });

        $out = [];

        foreach ($words as $w) {
            // Ancre = premier mot du groupe courant (et non un bas de page croissant) :
            // un glyphe à yMax anormal ne peut plus « avaler » les lignes suivantes.
            if ($out === [] || (float) $w['y0'] > ((float) $out[count($out) - 1][0]['y0']) + 3.0) {
                $out[] = [$w];
            } else {
                $out[count($out) - 1][] = $w;
            }
        }

        return $out;
    }

    /** Séparateur des colonnes de montants : entre les en-têtes « Débit » et « Crédit ». */
    private function detectSeparator(array $lines): ?float
    {
        foreach ($lines as $line) {
            $deb = null;
            $cred = null;

            foreach ($line as $w) {
                $n = mb_strtolower(trim($this->noAccents((string) $w['t'])));
                if ($n === 'debit' && $deb === null) {
                    $deb = $w;
                }
                if ($n === 'credit' && $cred === null) {
                    $cred = $w;
                }
            }

            if ($deb !== null && $cred !== null && (float) $deb['x1'] < (float) $cred['x0'] - 5) {
                return (((float) $deb['x1']) + ((float) $cred['x0'])) / 2;
            }
        }

        return null;
    }

    /** Convertit un montant français (« 1 200,50 », « 8,77 ») en float PHP exploitable. */
    private function toAmount(string $s): float
    {
        $s = preg_replace('/[\s\x{00A0}\x{202F}]/u', '', $s) ?? '';

        if (str_contains($s, ',')) {
            // Retire d'éventuels points de milliers résiduels (« 1.200,50 »),
            // puis la virgule devient le séparateur décimal.
            $s = preg_replace('/(?<=\d)\.(?=\d{3}(?:\D|$))/u', '', $s) ?? '';
            $s = str_replace(',', '.', $s);
        }

        return (float) $s;
    }

    /** Année la plus fréquente du document (les dates « DD.MM » en sont dépourvues). */
    private function inferYear(string $xml): int
    {
        preg_match_all('/\b(20\d{2})\b/', $xml, $m);
        $counts = array_count_values($m[1]);
        arsort($counts);
        $y = (int) (array_key_first($counts) ?? 0);

        return $y > 2000 ? $y : (int) date('Y');
    }

    /**
     * Montants d'une ligne — avec fusion des fragments éclatés par le PDF
     * (« 1 » + « 200,00 » → « 1500,00 ») et filtre de zone quand le séparateur
     * est connu (les nombres du libellé sont ainsi écartés).
     */
    private function extractAmounts(array $line, ?float $sep): array
    {
        $out = [];
        $n = count($line);

        for ($i = 0; $i < $n;) {
            $raw = trim((string) $line[$i]['t']);

            if (preg_match(self::AMT_RE, $raw, $sm)) {
                $out[] = [
                    'abs' => $this->toAmount($sm[2]),
                    'sign' => ($sm[1] ?? '') === '-' ? -1 : ((($sm[1] ?? '') === '+') ? 1 : null),
                    'cx' => ((float) $line[$i]['x0'] + (float) $line[$i]['x1']) / 2,
                    'raw' => $raw,
                ];
                $i++;
                continue;
            }

            // Fusion : mots adjacents (écart ≤ 10 pt) dont la concaténation est un montant.
            $merged = false;
            // NB : la longueur inclut le mot courant (n - i), pas n - i - 1, sinon les
            // milliers isolés en fin de ligne (« 1 » + « 500,00 ») ne peuvent jamais fusionner.
            for ($len = min(4, $n - $i); $len >= 2 && !$merged; $len--) {
                $gapOk = true;
                $prevEnd = (float) $line[$i]['x1'];

                for ($k = $i + 1; $k < $i + $len; $k++) {
                    if ((float) $line[$k]['x0'] - $prevEnd > 14) {
                        $gapOk = false;
                        break;
                    }
                    $prevEnd = (float) $line[$k]['x1'];
                }

                if (!$gapOk) {
                    continue;
                }

                $joinedTxt = '';
                for ($k = $i; $k < $i + $len; $k++) {
                    $joinedTxt .= (string) $line[$k]['t'];
                }
                $compact = str_replace(["\u{00A0}", ' '], '', $joinedTxt);

                if (preg_match(self::AMT_RE, $compact, $jm)) {
                    $out[] = [
                        'abs' => $this->toAmount($jm[2]),
                        'sign' => ($jm[1] ?? '') === '-' ? -1 : ((($jm[1] ?? '') === '+') ? 1 : null),
                        'cx' => ((float) $line[$i]['x0'] + (float) $line[$i + $len - 1]['x1']) / 2,
                        'raw' => trim($joinedTxt),
                    ];
                    $i += $len;
                    $merged = true;
                    break;
                }
            }

            if (!$merged) {
                $i++;
            }
        }

        if ($sep !== null) {
            // On ne garde que les nombres dans la zone des colonnes de montants :
            // les chiffres du libellé (« X4153 », « 23/10 »…) sont écartés.
            $out = array_values(array_filter($out, fn ($t) => (float) $t['cx'] >= (float) $sep - 95));
        }

        return $out;
    }

    private function blockText(array $block): string
    {
        return trim(preg_replace('/\s+/u', ' ', implode(' ', $block['textParts'] ?? [])) ?? '');
    }

    private function joinWords(array $line): string
    {
        $parts = [];
        foreach ($line as $w) {
            $parts[] = (string) $w['t'];
        }

        return trim(preg_replace('/\s+/u', ' ', str_replace("\u{00A0}", ' ', implode(' ', $parts))) ?? '');
    }

    private function noAccents(string $s): string
    {
        return str_replace(
            ['é', 'è', 'ê', 'ë', 'à', 'â', 'ç', 'ô', 'û', 'ù'],
            ['e', 'e', 'e', 'e', 'a', 'a', 'c', 'o', 'u', 'u'],
            $s
        );
    }

    private function stripNoise(string $s): string
    {
        return trim(preg_replace('/\s+/u', ' ', preg_replace('/[\x{00A8}\x{002A}\x{0023}\x{2013}\x{2014}\x{2026}]/u', '', $s)) ?? '');
    }

    private function suggestCategory(string $desc, array $catNorm): ?string
    {
        $low = mb_strtolower($this->noAccents($desc));

        foreach (self::SUGGESTIONS as $kw => $frag) {
            if (! str_contains($low, $kw)) {
                continue;
            }
            foreach ($catNorm as $name => $id) {
                if (str_contains((string) $name, $frag)) {
                    return (string) $id;
                }
            }
        }

        return null;
    }
}
