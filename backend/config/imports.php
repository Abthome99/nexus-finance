<?php

return [
    // Binaire pdftotext (poppler) pour l'extraction locale des relevés PDF (§21).
    // 100 % local — aucune donnée vers un service cloud. Surcharger via PDFTEXT_BIN.
    'pdftotext' => env('PDFTEXT_BIN', '/home/hermes/mamba/envs/nexus/bin/pdftotext'),
];