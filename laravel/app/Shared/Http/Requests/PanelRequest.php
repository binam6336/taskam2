<?php
declare(strict_types=1);
namespace KarlixLaravel\Shared\Http\Requests;

/** اعتبارسنجی نوع ورودی در Laravel؛ قواعد دامنه/مجوز در Service نگه داشته می‌شوند. */
class PanelRequest extends \Illuminate\Foundation\Http\FormRequest
{
    public function authorize(): bool { return true; }
    public function rules(): array
    {
        $rules=[];
        foreach(['title','description','note','content','mobile','email','password','project_title','project_description','message','q','due_date','due_time','reminder_unit','refs','repeat_kind','body','mode','client_ref','action','ref'] as $name) { $rules[$name]=['sometimes','nullable','string']; }
        if (str_ends_with($this->panel()->path(), '/workflow')) { $rules['routes'] = ['sometimes','array','size:4']; $rules['routes.*'] = ['string']; $rules['revision'] = ['sometimes','nullable','string','max:32']; $rules['graph']=['sometimes','array']; $rules['roster']=['sometimes','string','size:64']; }
        return $rules;
    }
    public function messages(): array { return ['string'=>'فیلد «:attribute» باید متن باشد.', 'routes.array'=>'مسیر فرآیند باید چهار نقش داشته باشد.', 'routes.size'=>'مسیر فرآیند باید چهار نقش داشته باشد.', 'revision.max'=>'نسخهٔ فرآیند نامعتبر است.','graph.array'=>'ساختار گراف فرآیند نامعتبر است.','roster.string'=>'نسخهٔ اعضای پروژه نامعتبر است.','roster.size'=>'نسخهٔ اعضای پروژه نامعتبر است.']; }
    protected function failedValidation(\Illuminate\Contracts\Validation\Validator $validator)
    {
        throw new \KarlixLaravel\Shared\Core\HttpException($this->panel()->isApi()?400:422,$validator->errors()->first(),'INVALID_INPUT');
    }
    protected function prepareForValidation(): void { $this->attributes->set('panel', \KarlixLaravel\Shared\Core\Request::capture());if(str_ends_with($this->panel()->path(),'/workflow') && is_string($this->input('graph')) && strlen($this->input('graph'))<=512000){$value=json_decode($this->input('graph'),true);if(is_array($value))$this->merge(['graph'=>$value]);} }
    public function panel(): \KarlixLaravel\Shared\Core\Request { return \KarlixLaravel\Shared\Core\Request::capture(); }
}
