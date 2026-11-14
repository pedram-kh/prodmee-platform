<?php

namespace App\Domain\Sicala\Models;

use App\Support\Tenancy\BelongsToCompany;

/**
 * A conversation in a company (scope C): inside the company, read only by its owner.
 *
 * @property string $company_id
 */
class CompanyConversation extends Conversation
{
    use BelongsToCompany;

    protected $table = 'company_ai_conversations';

    public static function messageClass(): string
    {
        return CompanyMessage::class;
    }

    public static function toolRunClass(): string
    {
        return CompanyToolRun::class;
    }
}
