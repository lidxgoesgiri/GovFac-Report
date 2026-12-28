<?php

namespace App\Modules\AiValidation\Support;

use App\Modules\AiValidation\Contracts\AiValidationResult;
use App\Modules\AiValidation\Contracts\AiVerdict;

/**
 * Where the AI thinks a report's photos come from, and what that means for the verdict.
 */
enum PhotoOrigin: string
{
    case Camera = 'camera';
    case Internet = 'internet';
    case AiSuspected = 'ai_suspected';
    case AiGenerated = 'ai_generated';

    public const REJECTION = 'Foto terdeteksi sebagai gambar buatan AI. Kirim foto asli yang diambil langsung di lokasi kerusakan.';

    private const MAX_REASONS = 5;

    /** Part of the prompt of every provider, so they all judge photos the same way. */
    public const INSTRUCTION = <<<'TEXT'
        Asal foto (photo_origin). Bila ada beberapa foto, nilai foto yang paling mencurigakan:
        - "ai_generated": foto dibuat oleh AI. Pilih ini bila salah satu berlaku:
          a. Ada tulisan, label, atau logo pembuat gambar AI pada foto, misalnya "AI generated", "Created with AI", "Dibuat dengan AI", "Meta AI", "Grok", "DALL-E", "Midjourney", atau bintang Gemini berujung empat di pojok.
          b. Tampilannya khas gambar AI: dua ciri atau lebih muncul bersamaan, misalnya cahaya dan komposisi sinematik seperti poster, latar yang kabur sangat halus, permukaan terlalu rapi atau berpola seragam, benda yang bentuknya mustahil atau saling menyatu, dan tulisan pada papan atau pelat yang tidak terbaca.
        - "ai_suspected": hanya ada satu kejanggalan ringan, sehingga belum bisa dipastikan.
        - "internet": foto stok, foto berita, atau ada watermark situs lain, tanpa ciri buatan AI.
        - "camera": foto biasa dari warga. Foto buram, gelap, miring, terkompresi, atau ber-cap waktu dan lokasi tetap "camera". Cap merek ponsel seperti "Shot on ... AI Camera" atau "AI Quad Camera" juga "camera", karena itu nama kamera, bukan gambar buatan AI.
        TEXT;

    /**
     * We decide this here instead of trusting the verdict: a model can recognise an AI image and still answer `flag`.
     */
    public function enforceOn(AiValidationResult $result): AiValidationResult
    {
        if ($this === self::AiGenerated) {
            $reasons = array_values(array_unique([self::REJECTION, ...$result->reasons]));

            return new AiValidationResult(
                AiVerdict::Fail,
                array_slice($reasons, 0, self::MAX_REASONS),
                $result->criticality,
                $result->score,
                $result->model,
            );
        }

        if ($this !== self::Camera && $result->verdict === AiVerdict::Pass) {
            return new AiValidationResult(
                AiVerdict::Flag,
                $result->reasons,
                $result->criticality,
                $result->score,
                $result->model,
                correction: $result->correction,
            );
        }

        return $result;
    }
}
