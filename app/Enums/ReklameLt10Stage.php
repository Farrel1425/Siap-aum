<?php

namespace App\Enums;

enum ReklameLt10Stage: string
{
    case FO = 'fo';
    case BO = 'bo';
    case TECHNICAL = 'technical';
    case TECHNICAL_REVIEW = 'technical_review';
    case SCHEDULE_VISIT = 'schedule_visit';
    case OPD_TECHNICAL = 'opd_technical';
    case JF_APPROVAL = 'jf_approval';
    case SIGN_APPROVAL = 'sign_approval';
    case COMPLETED_APPROVAL = 'completed_approval';
    case JF_RPR = 'jf_rpr';
    case SIGN_RPR = 'sign_rpr';
    case PAYMENT = 'payment';
    case JF_IPR = 'jf_ipr';
    case SIGN_IPR = 'sign_ipr';
    case REVISION_INITIAL = 'revision_initial';
    case REVISION_PAYMENT = 'revision_payment';
    case REJECTED = 'rejected';
    case COMPLETED = 'completed';

    public function label(): string
    {
        return match ($this) {
            self::FO => 'Verifikasi Front Office', self::BO => 'Verifikasi Back Office',
            self::TECHNICAL_REVIEW => 'Kajian Dokumen dan Kebutuhan Lapangan oleh Empat Tim Teknis',
            self::SCHEDULE_VISIT => 'Penjadwalan Verifikasi Lapangan oleh Back Office',
            self::OPD_TECHNICAL => 'Verifikasi Teknis Bakesbangpol', self::JF_APPROVAL => 'Verifikasi dan Penyusunan Persetujuan Materi oleh JF',
            self::SIGN_APPROVAL => 'Penandatanganan Persetujuan / Penolakan Materi', self::COMPLETED_APPROVAL => 'Selesai — Persetujuan Materi Terbit',
            self::TECHNICAL => 'Kajian Empat Tim Teknis', self::JF_RPR => 'Penyusunan RPR oleh JF',
            self::SIGN_RPR => 'Penandatanganan RPR', self::PAYMENT => 'Kelengkapan Pembayaran oleh Pemohon',
            self::JF_IPR => 'Penyusunan IPR oleh JF', self::SIGN_IPR => 'Penandatanganan IPR',
            self::REVISION_INITIAL => 'Revisi Berkas Awal oleh Pemohon', self::REVISION_PAYMENT => 'Revisi Kelengkapan Lanjutan',
            self::REJECTED => 'Selesai — Ditolak', self::COMPLETED => 'Selesai — IPR Terbit',
        };
    }
}
