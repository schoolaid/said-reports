<?php

namespace Said\ReportHub\Enums;

enum ReportRole: string
{
    case ADMIN = 'admin';
    case USER = 'user';
    case SCHOOL = 'school';
    case TENANT = 'tenant';
}
