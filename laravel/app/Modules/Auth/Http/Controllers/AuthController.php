<?php
declare(strict_types=1);

namespace KarlixLaravel\Modules\Auth\Http\Controllers;

use KarlixLaravel\Shared\Core\Audit;
use KarlixLaravel\Shared\Database\DB;
use KarlixLaravel\Shared\Files\Uploader;
use KarlixLaravel\Shared\Domain\StorageQuota;
use KarlixLaravel\Shared\Domain\Users\Services\AvatarPreset;
use KarlixLaravel\Shared\Auth\Authentication as Auth;
use KarlixLaravel\Shared\Auth\Captcha;
use KarlixLaravel\Shared\Http\Controllers\Controller;
use KarlixLaravel\Shared\Core\Session;
use KarlixLaravel\Shared\Core\Throttle;
use KarlixLaravel\Shared\Core\Validate;
use KarlixLaravel\Shared\Persistence\Repositories\UserModel;
use KarlixLaravel\Shared\Domain\Projects\Services\ProjectService;

final class AuthController extends Controller
{
    public function showLogin()
    {
        // هر بازدید بدون کوکی یک نشست مهمان (ردیف user_sessions) می‌سازد؛ از هر IP حداکثر ۶۰ نشست جدید در دقیقه
        if (!Session::hasCookie() && !\KarlixLaravel\Shared\Core\Throttle::attempt('guest_session', $this->request->rateIp(), 60, 60)) {
            header('Retry-After: 60');
            $this->abort(429, 'درخواست‌ها بیش از حد سریع است؛ چند لحظه بعد دوباره تلاش کنید.', 'RATE_LIMITED');
        }
        $this->view('auth/login', ['tab' => $this->request->query['tab'] ?? 'login'], ['title' => 'ورود به کارلیکس'], 'auth');
    }

    /** تصویر کپچای صفحه‌ی ورود (هر بار کد جدید) */
    public function captcha()
    {
        if (!Throttle::attempt('captcha_ip', $this->request->rateIp(), 60, 60)) {
            header('Retry-After: 60');
            $this->abort(429, 'درخواست‌ها بیش از حد سریع است؛ چند لحظه بعد دوباره تلاش کنید.', 'RATE_LIMITED');
        }
        Captcha::output();
    }

    public function login()
    {
        $mobile = \KarlixLaravel\Shared\Core\Creator::loginName($this->request->str('mobile', 100));
        $pass = (string) $this->request->input('password', '');
        Session::put('_old', ['mobile' => $this->request->str('mobile', 100), '_form' => 'login']);   // UI-009: مقدار فقط به فرم ورود برگردد
        // کپچا قبل از هر بررسی دیگر (و بدون ثبت در شمارنده‌های ورود): فقط حروف بزرگ
        if (Captcha::enabled() && !Captcha::verify($this->request->str('captcha', 20))) {
            Session::flash('کد امنیتی اشتباه است؛ کد جدید را وارد کنید.', 'error');
            $this->redirect('/login');
        }
        if ($mobile === null || $pass === '' || strlen($pass) > 200) {
            Session::flash('شماره موبایل یا رمز عبور اشتباه است.', 'error');
            $this->redirect('/login');
        }
        $r = Auth::attempt($mobile, $pass, $this->request, (bool) $this->request->input('remember'));
        if (!$r['ok']) {
            Session::flash($r['message'], 'error');
            $this->redirect('/login');
        }
        Session::forget('_old');
        $this->redirect('/');
    }

    public function register()
    {
        $req = $this->request;
        $first = $req->str('first_name', 100);
        $last = $req->str('last_name', 100);
        $mobileRaw = $req->str('mobile', 30);
        $email = $req->str('email', 150);
        $pass = (string) $req->input('password', '');
        $confirm = (string) $req->input('password_confirm', '');
        $avatar = $req->str('avatar_preset', 24);
        Session::put('_old', ['first_name' => $first, 'last_name' => $last, 'mobile' => $mobileRaw, 'email' => $email, 'avatar_preset' => $avatar, '_form' => 'register']);

        $fail = function (string $message, int $step = 1) {
            Session::flash($message, 'error');
            $this->redirect('/login?tab=register&step=' . $step);
        };

        if (!Throttle::attempt('register_ip', $req->rateIp(), 8, 3600)) {
            $fail('تعداد درخواست‌های ثبت‌نام از این شبکه زیاد است. بعداً تلاش کنید.');
        }
        if (!Validate::name($first) || !Validate::name($last)) {
            $fail('نام و نام‌خانوادگی نامعتبر است.');
        }
        $mobile = Validate::mobile($mobileRaw);
        if ($mobile === null) {
            $fail('شماره موبایل باید با فرمت ۰۹xxxxxxxxx باشد.', 2);
        }
        if ($email !== '' && !Validate::email($email)) {
            $fail('ایمیل نامعتبر است.', 3);
        }
        if ($err = Validate::passwordError($pass)) {
            $fail($err, 4);
        }
        if (!hash_equals($pass, $confirm)) {
            $fail('تکرار رمز عبور مطابقت ندارد.', 4);
        }
        $uploadedAvatar = null;
        $file = $req->file('avatar');
        if ($file !== null) {
            $image = Uploader::prepareSignupAvatar($file);
            if (!$image['ok']) {
                $fail($image['error'], 5);
            }
            $avatar = $uploadedAvatar = $image['name'];
        } elseif (!AvatarPreset::valid($avatar)) {
            $fail('یک آواتار انتخاب کنید یا تصویر شخصی آپلود کنید.', 5);
        }

        // پاسخ ثبت‌نام برای شماره/ایمیل تکراری و جدید یکسان است تا نشود وجود حساب‌ها را با فرم ثبت‌نام شمارش کرد
        $storageError = null;
        try {
            if (UserModel::mobileExists($mobile) || ($email !== '' && UserModel::emailExists($email))) {
                Auth::hash($pass);
                Audit::log(null, 'register_duplicate', ['mobile' => $mobile]);
            } else {
                $id = DB::transaction(static function () use ($mobile, $first, $last, $email, $pass, $avatar, $uploadedAvatar, &$storageError): int {
                    $id = Auth::register([
                        'mobile' => $mobile,
                        'first_name' => $first,
                        'last_name' => $last,
                        'email' => $email,
                        'password' => $pass,
                        'avatar' => $avatar,
                    ]);
                    if ($uploadedAvatar !== null) {
                        $storageError = StorageQuota::registerSignupAvatar($id, $uploadedAvatar);
                        if ($storageError !== null) {
                            throw new \RuntimeException($storageError);
                        }
                    }
                    return $id;
                });
                $uploadedAvatar = null; // تصویر از اینجا متعلق به حساب ثبت‌شده است.
                Audit::log($id, 'register');
                ProjectService::createSample($id);
            }
        } catch (\Throwable $e) {
            if ($storageError === null) {
                throw $e;
            }
        } finally {
            Uploader::delete('avatars', $uploadedAvatar);
        }
        if ($storageError !== null) {
            $fail($storageError, 5);
        }
        Session::forget('_old');
        Session::put('registered_mobile', $mobile);       // فرم ورود با همین شماره پر و فوکوس روی رمز عبور (یک‌بار)
        Session::flash('درخواست ثبت‌نام ثبت شد. با شماره موبایل و رمز خود وارد شوید؛ حساب پس از تأیید مدیر فعال می‌شود.', 'success');
        $this->redirect('/login');
    }

    public function logout()
    {
        // «خروج» داخل پنجره‌ی ورود به پنل کاربر فقط همان پنجره را می‌بندد؛ نشست مدیر نه
        if (($c = \KarlixLaravel\Shared\Core\Impersonation::current()) !== null) {
            \KarlixLaravel\Shared\Core\Impersonation::end((int) $c['id'], 'exit');
            \KarlixLaravel\Shared\Http\Response::redirect(app_base() . '/admin');
        }
        $ep = $this->request->str('push_endpoint', 1000);
        if ($ep !== '' && ($uid = Auth::id())) {
            \KarlixLaravel\Shared\Domain\Notifications\Services\Push::unsubscribe($uid, $ep);          // اشتراک اعلان همین مرورگر از حساب جدا شود
        }
        Auth::logout();
        Session::start();
        Session::flash('با موفقیت از سامانه خارج شدید.', 'success');
        $this->redirect('/login');
    }

    /** شبکه عوض شده: فقط رمز دوباره (نشست و صفحه‌ی کاربر حفظ می‌شود) */
    public function showReauth()
    {
        $u = Auth::reauthUser();
        if ($u === null) {
            $this->redirect(Auth::check() ? '/' : '/login');
        }
        $this->view('auth/reauth', ['u' => $u], ['title' => 'تأیید دوباره‌ی رمز'], 'auth');
    }

    public function reauth()
    {
        [$ok, $msg] = Auth::reauth((string) $this->request->input('password', ''), $this->request);
        if (!$ok) {
            Session::flash($msg, 'error');
            $this->redirect(Auth::needsReauth() ? '/reauth' : '/login');
        }
        $this->redirect('/');
    }

    public function reauthCancel()
    {
        Auth::logout();
        Session::start();
        Session::flash('با موفقیت از سامانه خارج شدید.', 'success');
        $this->redirect('/login');
    }

    public function pending()
    {
        $u = $this->user();
        if ($u['status'] === 'active' || $u['status'] === 'deactivated') {
            $this->redirect('/');
        }
        $this->view('auth/pending', ['status' => $u['status']], ['title' => 'وضعیت حساب'], 'auth');
    }

    public function pendingStatus()
    {
        $u = $this->user();
        $this->json(['status' => $u['status'], 'active' => $u['status'] === 'active']);
    }

    public function home()
    {
        $u = Auth::user();
        if ($u === null) {
            $this->redirect('/login');
        }
        if ($u['role'] === 'admin' && $u['status'] === 'active' && !Auth::isImpersonating()) {
            $this->redirect('/admin');
        }
        $this->redirect(in_array($u['status'], ['active', 'deactivated'], true) ? '/dashboard' : '/pending');
    }
}
