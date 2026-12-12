<?php

namespace App\Domain\Attachments\Enums;

/**
 * What a file is (attachments.category, database design §3.1) and which file types it accepts.
 */
enum AttachmentCategory: string
{
    case Label = 'label';
    case Artwork = 'artwork';
    case StagePhoto = 'stage_photo';
    case QcPhoto = 'qc_photo';
    case Invoice = 'invoice';
    case SheetExport = 'sheet_export';
    case RemittanceFile = 'remittance_file';
    case BankStatement = 'bank_statement';
    case ReturnPhoto = 'return_photo';
    case Report = 'report';

    /**
     * @return list<string> lower-case file extensions
     */
    public function allowedExtensions(): array
    {
        $images = ['jpg', 'jpeg', 'png', 'webp'];

        return match ($this) {
            self::Label, self::Invoice => ['pdf'],
            self::Artwork => [...$images, 'pdf'],
            self::StagePhoto, self::QcPhoto, self::ReturnPhoto => $images,
            self::SheetExport, self::Report => ['pdf', 'xlsx', 'csv'],
            self::RemittanceFile, self::BankStatement => ['csv', 'xlsx', 'pdf'],
        };
    }
}
