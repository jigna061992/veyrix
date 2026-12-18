<?php

namespace App\Http\Controllers\Users;

use Illuminate\Support\Facades\Validator;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Models\User;
use Hash;
use Log;

class SigninController extends Controller
{
    //
    public function signin(){
        $page_titel = 'Sign In';
        return view('users.sign-in', compact('page_titel'));
    }
    
    public function forgotpass(){
        $page_titel = 'Forgot Password';
        return view('users.forgot-pass', compact('page_titel'));
    }

    /**
     * Public, no-login dashboard lookup — confirmed intentional: replaces
     * the old member-lookup page (which required being logged in AND only
     * allowed searching your own downline) with a fully public one anyone
     * can use from the login screen, by either System ID or wallet address,
     * for ANY member on the platform.
     *
     * Renders the EXACT SAME users.dashboard view a real logged-in member
     * sees (not a separate hand-built page) — Auth::onceUsingId() resolves
     * Auth::user() to the target member for THIS response only, so every
     * Auth::user() call throughout that view/its layout works unmodified,
     * without ever touching the visitor's real session: nothing is
     * persisted, no cookie is written, and the very next request (e.g.
     * clicking any button on that page) is anonymous again — there is no
     * way for a visitor to gain real access to the account this way, only
     * to view this one read-only render of it.
     */
    public function publicMemberDashboard(Request $request)
    {
        $systemId = trim((string) $request->query('system_id', ''));
        $wallet = trim((string) $request->query('wallet', ''));

        $target = null;
        $error = null;

        if ($systemId === '' && $wallet === '') {
            return redirect('/sign-in');
        }

        if ($systemId !== '') {
            $target = User::where('system_id', $systemId)->first();
            if ($target === null) {
                $error = 'No member found with that System ID.';
            }
        } else {
            // Wallet-derived username can carry a '-suffix' (see
            // WithdrawalController::submitWithdrawalRequest()) — match on
            // the address itself, not an exact username string, so a
            // suffixed account is still found.
            $normalized = strtolower(trim(explode('-', $wallet)[0]));
            $target = User::where('username', 'like', $normalized.'%')->first();
            if ($target === null) {
                $error = 'No member found with that wallet address.';
            }
        }

        if ($target === null) {
            return redirect('/sign-in')->with('lookup_error', $error);
        }

        Auth::onceUsingId($target->id);

        $page_titel = 'Dashboard';
        $dashboard = app(\App\Http\Controllers\Users\DashboardController::class);
        $fx = $dashboard->buildDashboardStats($target, false);
        $object = $dashboard->referralSummary($target);

        return view('users.dashboard', compact('page_titel', 'fx', 'object'))
            ->with('publicReadOnlyView', true);
    }

    public function submitSigninOld(Request $request){
        try{
            $request->validate([
                'username' => 'required',
                'password' => 'required|min:6'
            ]);

            $data = $request->all();

            $credentials = $request->only('username', 'password');

            if(Auth::attempt($credentials))
            {
                $userStatus = Auth::User()->status;
                
                if($userStatus == '1') 
                {
                    Auth::logout();
                    return response()->json(array('success'=> false,'error'=> 'Invalid login credential.'), 200);
                }
                
                return response()->json(array('success'=> true, 'error'=> ''), 200);
            }
            else
            {
                return response()->json(array('success'=> false,'error'=> 'Invalid login credential.'), 200);
            }
        }catch(\Exception $exception){
            Log::error($exception);
            return response()->json(array('success'=> false,'error'=> 'Invalid request data send.'), 200);
        }
    }

    /**
     * Step 1 of wallet sign-in: a one-time message for the wallet to sign.
     * Signing is free (no gas, no transaction); it only proves the person
     * holds the wallet's key. Valid for 5 minutes, used once.
     */
    public function signinMessage(Request $request)
    {
        $wallet = strtolower(trim((string) $request->input('wallet')));
        if (!preg_match('/^0x[0-9a-f]{40}$/', $wallet)) {
            return response()->json(['success' => false, 'error' => 'Invalid wallet address.']);
        }

        $message = "Veyrix sign-in\n\n"
            ."Wallet: ".$wallet."\n"
            ."Nonce: ".bin2hex(random_bytes(16))."\n"
            ."Time: ".now()->toIso8601String()."\n\n"
            ."This signature only proves you own this wallet. It costs no gas and sends no money.";

        $request->session()->put('wallet_login', [
            'wallet' => $wallet,
            'message' => $message,
            'expires' => time() + (int) config('veyrix.chain.sign_in_ttl_seconds', 300),
        ]);

        return response()->json(['success' => true, 'message' => $message]);
    }

    /** Step 2: log in only with a valid signature of that message by that wallet. */
    public function submitSignin(Request $request) {
        try {
            $request->validate([
                'wallet' => 'required',
                'signature' => 'required',
            ]);

            $wallet = strtolower(trim((string) $request->input('wallet')));
            $pending = $request->session()->pull('wallet_login'); // one use only

            if (!is_array($pending) || ($pending['wallet'] ?? '') !== $wallet || (int) ($pending['expires'] ?? 0) < time()) {
                return response()->json(['success' => false, 'error' => 'Sign-in request expired. Please try again.']);
            }

            if (!\App\Services\Veyrix\Chain\WalletSignature::verify($pending['message'], (string) $request->input('signature'), $wallet)) {
                return response()->json(['success' => false, 'error' => 'Signature does not match this wallet.']);
            }

            $user = User::whereRaw('LOWER(username) = ?', [$wallet])->where('status', '=', 0)->first();

            // Chain mode: joined on the contract but the panel has not read it yet
            // (page closed right after the register() transaction) -> read it now.
            $chain = app(\App\Services\Veyrix\Chain\VeyrixChain::class);
            if ($user === null && $chain->enabled()) {
                try {
                    app(\App\Services\Veyrix\Chain\VeyrixChainSync::class)->sync();
                } catch (\Throwable $e) {
                    Log::warning('Veyrix chain sync at sign-in: '.$e->getMessage());
                }
                $user = User::whereRaw('LOWER(username) = ?', [$wallet])->where('status', '=', 0)->first();
            }

            if ($user != null) {
                Auth::guard('web')->login($user);
                $request->session()->regenerate();

                return response()->json(array('success'=> true, 'error'=> ''), 200);
            }

            return response()->json(array('success'=> false,'error'=> 'No account for this wallet. Please sign up first.'), 200);
        } catch(\Exception $exception) {
            Log::error($exception);
            return response()->json(array('success'=> false,'error'=> 'Invalid request data send.'), 200);
        }
    }
        
    public function submitForgotPasswordOld(Request $request){
        try{
            $request->validate([
                'username' => 'required',
            ]);

            $data = $request->all();
            
            $password = rand(111111,999999); 
            
            $user = User::where('username',$data["username"])->first();
            if($user == null){
                return response()->json(array('success'=> false,'error'=> 'Invalid username.'), 200);
            }
            $user->password = Hash::make($password);
            $user->save();
            
            $emailrCon = app('App\Http\Controllers\EmailController');
            // $send = $emailrCon->sendForgotpassword($user->email, $user->username, $password);
            
            return response()->json(array('success'=> true, 'error'=> ''), 200);
        }catch(\Exception $exception){
            Log::error($exception);
            return response()->json(array('success'=> false,'error'=> 'Invalid request data send.'), 200);
        }
    }
}
