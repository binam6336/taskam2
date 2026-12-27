<?php
namespace KarlixLaravel\Modules\Admin\Http\Requests;
// بررسی مجوز نقش در middleware و Policy است؛ قواعد دامنه در سرویس‌های مشترک باقی می‌مانند.
final class AdminRequest extends \KarlixLaravel\Shared\Http\Requests\PanelRequest
{
    public function rules(): array
    {
        $rules = parent::rules();
        if ($this->method() === 'POST' && str_ends_with($this->panel()->path(), '/quota') && (string)$this->input('reset') !== '1') {
            foreach (['daily','monthly','total','storage'] as $name) {
                $rules[$name] = ['sometimes','nullable', static function ($attribute, $value, $fail): void {
                    if (!is_scalar($value)) $fail('مقدار سهمیه باید عدد یا نامحدود باشد.');
                }];
            }
        }
        return $rules;
    }
}
