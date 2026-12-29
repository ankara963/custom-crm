<?php

namespace App\Models;

use App\Models\Concerns\DemoRecord;
use App\Models\Concerns\DirectoryEntry;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['name', 'code', 'normalized_name', 'active'])]
class Service extends Model
{
    use DemoRecord, DirectoryEntry, HasFactory;
}
