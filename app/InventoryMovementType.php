<?php

namespace App;

enum InventoryMovementType: string
{
    case Initial = 'initial';
    case Entry = 'entry';
    case Exit = 'exit';
    case AdjustmentIn = 'adjustment_in';
    case AdjustmentOut = 'adjustment_out';
}
