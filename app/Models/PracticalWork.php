<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property list<string> $concepts
 */
class PracticalWork extends Model
{
    protected $table = 'practical_works';

    protected $primaryKey = 'work_id';

    // This table does not have created_at and updated_at columns.
    public $timestamps = false;

    protected $attributes = ['concepts' => '[]'];

    protected $fillable = [
        'user_id',
        'course_id',
        'work_type',
        'title',
        'description',
        'github_url',
        'concepts',
    ];

    protected function casts(): array
    {
        return [
            'concepts' => 'array',
            'submitted_at' => 'datetime',
        ];
    }
}
