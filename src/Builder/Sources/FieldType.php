<?php

namespace Said\ReportHub\Builder\Sources;

enum FieldType: string
{
    case Text = 'text';
    case Number = 'number';
    case Currency = 'currency';
    case Date = 'date';
    case Datetime = 'datetime';
    case Boolean = 'boolean';
    case Enum = 'enum';
    case Link = 'link';
}
