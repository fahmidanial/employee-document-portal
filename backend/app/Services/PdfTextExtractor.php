<?php

namespace App\Services;

use Smalot\PdfParser\Parser;
use Throwable;

class PdfTextExtractor
{
    public function __construct(
        private readonly Parser $parser,
    ) {
    }

    public function extractFromPath(string $absolutePath): ?string
    {
        try {
            $pdf = $this->parser->parseFile($absolutePath);
            $rawText = $pdf->getText();
        } catch (Throwable) {
            return null;
        }

        $normalized = $this->normalize($rawText);

        return $normalized === '' ? null : $normalized;
    }

    private function normalize(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', ' ', $text) ?? $text;
        $text = preg_replace('/\s+/u', ' ', $text) ?? $text;

        return trim($text);
    }
}
