<?php

namespace App\Modules\BusinessTemplate\Enums;

enum FieldType: string
{
    case Text = 'text';
    case Integer = 'integer';
    case Money = 'money';
    case Boolean = 'boolean';
    case Select = 'select';
    case Time = 'time';
}
