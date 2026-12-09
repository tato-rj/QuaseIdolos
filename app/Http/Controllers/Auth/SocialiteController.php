<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Laravel\Socialite\Facades\Socialite;
use App\Models\{User, SocialAccount};

class SocialiteController extends Controller
{
    protected $drivers = ['github', 'facebook', 'google', 'instagram'];

    public function redirect($driver)
    {
        $this->validateDriver($driver);

        return Socialite::driver($driver)->stateless()->redirect();
    }

    public function callback($driver)
    {
        $this->validateDriver($driver);

        try {
            $socialUser = Socialite::driver($driver)->stateless()->user();

            if ($socialAccount = SocialAccount::bySocialId($socialUser->getId())->first()) {
                $this->existingSocialAccount($socialAccount, $socialUser);
            } elseif ($user = User::byEmail($socialUser->getEmail())->first()) {
                $this->newSocialAccount($driver, $user, $socialUser);
            } else {
                $this->newUser($driver, $socialUser);
            }

            $intended = session('url.intended', '');
            $gigId = basename($intended);
            if (ctype_digit($gigId) && $intended === route('gig.entry', $gigId))
                return redirect()->intended();

            return redirect()->route('home');
        } catch (\Exception $e) {
            bugreport($e);
            throwValidationException('Não conseguimos entrar com o ' . $driver . ', por favor tente novamente.');
        }
    }

    public function unlink(SocialAccount $socialAccount, User $user = null)
    {
        $this->authorize('update', $user ?? User::class);

        $socialAccount->delete();

        return back()->with('success', 'Esse provedor foi removido com sucesso');
    }

    public function existingSocialAccount($socialAccount, $socialUser)
    {
        if (! $socialAccount->user->hasOwnAvatar())
            $socialAccount->user->update(['avatar_url' => $this->saveLargeAvatar($socialUser->getAvatar())]);

        \Auth::login($socialAccount->user, $remember = true);
    }

    public function newSocialAccount($driver, $user, $socialUser)
    {
        $user->socialAccounts()->create([
            'social_provider' => $driver,
            'social_id' => $socialUser->getId(),
            'social_token' => $socialUser->token,
            'social_refresh_token' => $socialUser->refreshToken
        ]);

        if (! $user->hasOwnAvatar())
            $user->update(['avatar_url' => $this->saveLargeAvatar($socialUser->getAvatar())]);

        \Auth::login($user, $remember = true);
    }

    public function newUser($driver, $socialUser)
    {
        $user = User::create([
            'name' => ucfirst($socialUser->getName()),
            'email' => $socialUser->getEmail(),
            'avatar_url' => $this->saveLargeAvatar($socialUser->getAvatar()),
        ]);

        $user->socialAccounts()->create([
            'social_provider' => $driver,
            'social_id' => $socialUser->getId(),
            'social_token' => $socialUser->token,
            'social_refresh_token' => $socialUser->refreshToken
        ]);

        $user->guessGender();

        \Auth::login($user, $remember = true);
    }

    public function saveLargeAvatar($image)
    {
        return str_replace('=s96-c', '=s400-c', str_replace('type=normal', 'type=large', $image));
    }

    public function validateDriver($driver)
    {
        if (! in_array($driver, $this->drivers))
            throwValidationException('Infelizmente não podemos fazer o login com esse provedor');
    }
}
