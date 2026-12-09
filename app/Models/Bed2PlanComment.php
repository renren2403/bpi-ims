<?php
#Bed2PlanComment.php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Bed2PlanComment extends Model
{
    /**
     * Supported cell keys mapped to human-readable labels.
     *
     * @var array<string, string>
     */
    public const CELL_LABELS = [
        'program' => 'Program / PAP',
        'activity' => 'Activity',
        'sub_activity' => 'Sub-activity',
        'sub_group' => 'Sub-group',
        'indicator' => 'Key Indicator',
        'annual_target' => 'Annual Target',
        'm1_target' => 'January (M1)',
        'm2_target' => 'February (M2)',
        'm3_target' => 'March (M3)',
        'q1_target' => 'Quarter 1 (Q1)',
        'm4_target' => 'April (M4)',
        'm5_target' => 'May (M5)',
        'm6_target' => 'June (M6)',
        'q2_target' => 'Quarter 2 (Q2)',
        'm7_target' => 'July (M7)',
        'm8_target' => 'August (M8)',
        'm9_target' => 'September (M9)',
        'q3_target' => 'Quarter 3 (Q3)',
        'm10_target' => 'October (M10)',
        'm11_target' => 'November (M11)',
        'm12_target' => 'December (M12)',
        'q4_target' => 'Quarter 4 (Q4)',
    ];

    /**
     * Ordered quarter groups with monthly and quarterly column definitions.
     *
     * @var array<int, array<string, mixed>>
     */
    public const QUARTER_PERIODS = [
        [
            'label' => '1st Quarter',
            'quarter_key' => 'q1_target',
            'quarter_short' => 'Q1',
            'quarter_label' => 'Quarter 1 (Q1)',
            'head_bg' => 'bg-emerald-100 text-emerald-950 border-r border-emerald-300',
            'month_head_bg' => 'bg-emerald-50/50 text-emerald-900 border-r border-slate-200',
            'quarter_head_bg' => 'bg-emerald-200/80 text-emerald-950 border-r border-emerald-300',
            'hier_month_bg' => 'bg-emerald-50/15 border-r border-slate-200',
            'hier_quarter_bg' => 'bg-emerald-100/40 border-r border-emerald-300',
            'month_cell_bg' => 'bg-white',
            'quarter_cell_bg' => 'bg-emerald-50/40',
            'quarter_border' => 'border-r border-emerald-300',
            'foot_quarter_bg' => 'bg-emerald-100/60 border-r border-emerald-300',
            'months' => [
                ['key' => 'm1_target', 'short' => 'Jan', 'label' => 'January (M1)'],
                ['key' => 'm2_target', 'short' => 'Feb', 'label' => 'February (M2)'],
                ['key' => 'm3_target', 'short' => 'Mar', 'label' => 'March (M3)'],
            ],
        ],
        [
            'label' => '2nd Quarter',
            'quarter_key' => 'q2_target',
            'quarter_short' => 'Q2',
            'quarter_label' => 'Quarter 2 (Q2)',
            'head_bg' => 'bg-sky-100 text-sky-950 border-r border-sky-300',
            'month_head_bg' => 'bg-sky-50/50 text-sky-900 border-r border-slate-200',
            'quarter_head_bg' => 'bg-sky-200/80 text-sky-950 border-r border-sky-300',
            'hier_month_bg' => 'bg-sky-50/15 border-r border-slate-200',
            'hier_quarter_bg' => 'bg-sky-100/40 border-r border-sky-300',
            'month_cell_bg' => 'bg-white',
            'quarter_cell_bg' => 'bg-sky-50/40',
            'quarter_border' => 'border-r border-sky-300',
            'foot_quarter_bg' => 'bg-sky-100/60 border-r border-sky-300',
            'months' => [
                ['key' => 'm4_target', 'short' => 'Apr', 'label' => 'April (M4)'],
                ['key' => 'm5_target', 'short' => 'May', 'label' => 'May (M5)'],
                ['key' => 'm6_target', 'short' => 'Jun', 'label' => 'June (M6)'],
            ],
        ],
        [
            'label' => '3rd Quarter',
            'quarter_key' => 'q3_target',
            'quarter_short' => 'Q3',
            'quarter_label' => 'Quarter 3 (Q3)',
            'head_bg' => 'bg-amber-100 text-amber-950 border-r border-amber-300',
            'month_head_bg' => 'bg-amber-50/50 text-amber-900 border-r border-slate-200',
            'quarter_head_bg' => 'bg-amber-200/80 text-amber-950 border-r border-amber-300',
            'hier_month_bg' => 'bg-amber-50/15 border-r border-slate-200',
            'hier_quarter_bg' => 'bg-amber-100/40 border-r border-amber-300',
            'month_cell_bg' => 'bg-white',
            'quarter_cell_bg' => 'bg-amber-50/40',
            'quarter_border' => 'border-r border-amber-300',
            'foot_quarter_bg' => 'bg-amber-100/60 border-r border-amber-300',
            'months' => [
                ['key' => 'm7_target', 'short' => 'Jul', 'label' => 'July (M7)'],
                ['key' => 'm8_target', 'short' => 'Aug', 'label' => 'August (M8)'],
                ['key' => 'm9_target', 'short' => 'Sep', 'label' => 'September (M9)'],
            ],
        ],
        [
            'label' => '4th Quarter',
            'quarter_key' => 'q4_target',
            'quarter_short' => 'Q4',
            'quarter_label' => 'Quarter 4 (Q4)',
            'head_bg' => 'bg-purple-100 text-purple-950 border-r border-purple-300',
            'month_head_bg' => 'bg-purple-50/50 text-purple-900 border-r border-slate-200',
            'quarter_head_bg' => 'bg-purple-200/80 text-purple-950 border-r border-purple-300',
            'hier_month_bg' => 'bg-purple-50/15 border-r border-slate-200',
            'hier_quarter_bg' => 'bg-purple-100/40 border-r border-purple-300',
            'month_cell_bg' => 'bg-white',
            'quarter_cell_bg' => 'bg-purple-50/40',
            'quarter_border' => 'border-r border-purple-300',
            'foot_quarter_bg' => 'bg-purple-100/60 border-r border-purple-300',
            'months' => [
                ['key' => 'm10_target', 'short' => 'Oct', 'label' => 'October (M10)'],
                ['key' => 'm11_target', 'short' => 'Nov', 'label' => 'November (M11)'],
                ['key' => 'm12_target', 'short' => 'Dec', 'label' => 'December (M12)'],
            ],
        ],
    ];

    protected $fillable = [
        'bed2_plan_id',
        'user_id',
        'cell_key',
        'comment',
    ];

    public function bed2Plan(): BelongsTo
    {
        return $this->belongsTo(Bed2Plan::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function cellLabel(): string
    {
        return self::CELL_LABELS[$this->cell_key] ?? ucfirst(str_replace('_', ' ', $this->cell_key));
    }
}
