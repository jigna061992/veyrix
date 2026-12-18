<?php

namespace App\Http\Controllers\Admin;
use Illuminate\Support\Facades\Auth;
use Illuminate\Http\Request;
use App\Http\Requests;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Input;
use Illuminate\Support\Facades\Validator;
use App\Http\Controllers\Session;
use App\Jobs\PostActivationWork;
use Illuminate\Support\Facades\Hash;

use App\Models\User;

use Carbon\Carbon;
use Log;
use Mail;
use Yajra\DataTables\DataTables;
use DB;

class MemberController extends Controller
{
    public function editmember($id){
		$page_titel = "Edit Member";
		$member = User::find($id);
        return view('admin.edit-member', compact('page_titel','member'));
    }


    public function backLogin(Request $request){
        try{
            $v = Validator::make($request->all(), [
                'id' => 'required',
            ]);

            if($v->fails())
            {
				return response()->json(array('success'=>false,'error_code'=> 'INVALID_REQUEST_DATA'), 200);
            }

            $id = $request->id;

            $check = Auth::user();
			if($check == null){
				return response()->json(array('success'=>false,'error_code'=> 'SESSION_INVALID'), 200);
			}         

            $user = User::find($id);

            if($user != null){
                Auth::guard('web')->login($user);

                return response()->json(array('success'=> true, 'error_code'=> ''), 200);
            }else{
                return response()->json(array('success'=>false,'error_code'=> 'INVALID_MEMBER'), 200); 
            }
        }catch(\Exception $exception){
            Log::error($exception);
            return response()->json(array('success'=>false,'error_code'=> 'UNEXPECTED_ERROR_OCCURED'), 200);
        }
    }
    
    public function updateMemberDetails(Request $request)
    {
        try {
            $v = Validator::make($request->all(), [
                'member_id' => 'required',
            ]);

            if($v->fails())
            {
				return response()->json(array('success'=>false,'error_code'=> 'INVALID_REQUEST_DATA'), 200);
            }

            $member_id = $request->member_id;
            
            $password = $request->password;
            
            $uesrname = $request->uesrname;
            $firstname = $request->firstname;
            $lastname = $request->lastname;
            $status = $request->status;
            $w_status = $request->w_status;
            $wt_status = $request->wt_status;

            $check = Auth::user();
			if($check == null)
			{
				return response()->json(array('success'=>false,'error_code'=> 'SESSION_INVALID'), 200);
			}         

            $user = User::find($member_id);
            
            if($user->username != $uesrname)
            {
                $chkaffr = User::where('username','=',$uesrname)->first();
                if($chkaffr != null)
                {
                    return response()->json(array('success'=>false,'error_code'=> 'INVITE_CODE_ALREADY_EXISTS'), 200);
                }
            }

            if($user != null)
            {
                if($password != null)
                {
                    $user->password = Hash::make($password);
                }
                
                if($user->username != $uesrname)
                {
                    $user->username = $uesrname;
                }
                
                $user->firstname = $firstname;
                $user->lastname = $lastname;
                $user->status = $status;
                $user->w_status = $w_status;
                $user->is_topup = $wt_status;
                $user->save();
 
                return response()->json(array('success'=> true, 'error_code'=> ''), 200);
            } else {
                return response()->json(array('success'=>false,'error_code'=> 'INVALID_MEMBER'), 200); 
            }
        } catch(\Exception $exception) {
            Log::error($exception);
            return response()->json(array('success'=>false,'error_code'=> 'UNEXPECTED_ERROR_OCCURED'), 200);
        }
    }
}
