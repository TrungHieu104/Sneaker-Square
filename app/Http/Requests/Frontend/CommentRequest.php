<?php

namespace App\Http\Requests\Frontend;

use App\Enums\OrderStatus;
use App\Services\UserEventLog;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;

/**
 * A product review.
 *
 * Both halves of the decision live here now — who may review, and what a
 * review has to contain. The controller used to hold the purchase check itself
 * and then borrow these rules through `(new CommentRequest)->rules()`, which
 * meant instantiating a request object purely to read a property off it.
 */
class CommentRequest extends FormRequest
{
    /**
     * Only a signed-in customer who has actually received this product.
     */
    public function authorize(): bool
    {
        if (! Auth::check()) {
            return false;
        }

        return DB::table('order')
            ->join('order_details', 'order.order_id', '=', 'order_details.order_id')
            ->where('order.user_id', Auth::id())
            ->where('order_details.pro_id', $this->route('pro_id'))
            ->where('order.order_status', OrderStatus::Completed)
            ->exists();
    }

    /**
     * Sends the customer back with an explanation instead of a bare 403.
     */
    protected function failedAuthorization(): void
    {
        app(UserEventLog::class)->markReturning();

        Session::flash('iconMessage', 'error');

        throw new HttpResponseException(
            back()->with('message', Auth::check()
                ? 'Bạn chỉ có thể đánh giá sản phẩm sau khi đã mua và nhận hàng thành công.'
                : 'Bạn cần đăng nhập để đánh giá sản phẩm.')
        );
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'comment_content' => ['required', 'min:5'],
            'comment_name' => ['nullable', 'min:5', 'max:255'],
            'comment_email' => ['nullable', 'min:5', 'max:255', 'email:filter'],
            'rating' => ['required', 'integer', 'between:1,5'],
        ];
    }

    public function messages()
    {
        return [
            'comment_content.required' => 'Vui lòng nhập nội dung đánh giá!',
            'comment_content.min' => 'Nội dung đánh giá quá ngắn!',
            'comment_name.min' => 'Họ tên quá ngắn!',
            'comment_name.max' => 'Họ tên quá dài!',
            'comment_email.min' => 'Email quá ngắn!',
            'comment_email.max' => 'Email tên quá dài!',
            'comment_email.email' => 'Nhập email chưa đúng định dạng!',
            'rating.required' => 'Vui lòng chọn số sao đánh giá!',
            'rating.integer' => 'Số sao đánh giá phải là số nguyên!',
            'rating.between' => 'Số sao đánh giá phải từ 1 đến 5!',
        ];
    }

    /**
     * Sent back to the page the review was written on, which is not another look at it.
     */
    protected function failedValidation(Validator $validator): void
    {
        app(UserEventLog::class)->markReturning();

        parent::failedValidation($validator);
    }
}
