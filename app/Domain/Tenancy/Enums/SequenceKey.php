<?php

namespace App\Domain\Tenancy\Enums;

/**
 * Per-business document number sequences (database design §1.3). Every new business gets one
 * row per case in tenant_sequences.
 */
enum SequenceKey: string
{
    case Order = 'order';
    case Requirement = 'requirement';
    case Batch = 'batch';
    case PurchaseOrder = 'purchase_order';
    case GoodsReceipt = 'goods_receipt';
    case PickList = 'pick_list';
    case Shipment = 'shipment';
    case Rto = 'rto';
    case CustomerReturn = 'return';
    case Refund = 'refund';
    case CodRemittance = 'cod_remittance';
    case ReturnedStockLot = 'returned_stock_lot';

    public function prefix(): string
    {
        return match ($this) {
            self::Order => 'ORD-',
            self::Requirement => 'REQ-',
            self::Batch => 'BAT-',
            self::PurchaseOrder => 'PO-',
            self::GoodsReceipt => 'GRN-',
            self::PickList => 'PCK-',
            self::Shipment => 'SHP-',
            self::Rto => 'RTO-',
            self::CustomerReturn => 'RET-',
            self::Refund => 'RFD-',
            self::CodRemittance => 'CODR-',
            self::ReturnedStockLot => 'RSL-',
        };
    }

    public function padding(): int
    {
        return 6;
    }
}
