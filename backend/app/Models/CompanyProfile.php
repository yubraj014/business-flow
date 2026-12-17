<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $legal_name
 */
class CompanyProfile extends Model
{
    /** Tenant model: always lives in the current business's database. */
    protected $connection = 'tenant';

    protected $table = 'company_profile';

    protected $fillable = [
        'legal_name', 'trading_name', 'gst_number', 'nzbn', 'email', 'phone',
        'address_line1', 'address_line2', 'city', 'postcode', 'country', 'logo_path',
    ];
}
