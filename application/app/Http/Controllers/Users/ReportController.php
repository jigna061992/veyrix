<?php

namespace App\Http\Controllers\Users;

use Illuminate\Support\Facades\Validator;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Auth;
use Yajra\DataTables\DataTables;
use Illuminate\Http\Request;
use App\Models\LevelReferral;

use App\Models\User;
use Log;
use DB;

class ReportController extends Controller
{
    public function myreferral(){
        $page_titel = 'My Referral';          
        return view('users.my-referral', compact('page_titel'));
    }

    public function downlinerep($leg){
        if ($leg == 'A') { $position = ''; } 
        else if ($leg == 'L') { $position = 'Left '; }
        else if ($leg == 'R') { $position = 'Right '; }
        
        $page_titel = $position.'Downline Report';       

        return view('users.downline-report', compact('page_titel', 'leg'));
    }


    // ====================================================================================================================================================================

    public function getReferralList(Request $request)
    {
        /* $objects = User::where('referral_id', Auth::user()->id)
                       ->orderBy('created_at','desc')
                       ->select('id', 'username', 'firstname', 'lastname', 'activation_date', 'self_investment', 'kit_id', 'created_at')
                       ->get();
        return Datatables::of($objects)->make(true); */
        
        ## Read value
        $paidsearch = $request->get('paidsearch');
        $legsearch = $request->get('legsearch');
        
      	$draw = $request->get('draw');
        $start = $request->get("start");
        $length = $request->get("length"); // Rows display per page
    
        // Total records
        $listdownline = User::where('referral_id', Auth::user()->id)->orderBy('created_at','desc');
        
        if(isset($paidsearch))
        {
            if($paidsearch == 1)
            {
                $listdownline = $listdownline->where('kit_id','>',0);
            }
            else if($paidsearch == 0)
            {
                $listdownline = $listdownline->where('kit_id','<=',0);
            }
        }
                      
        $totalRecords = $listdownline->count();
        
        $totalRecordswithFilter = $totalRecords;
        
        $records = $listdownline->select('id', 'leg', 'username', 'firstname', 'lastname', 'activation_date', 'self_investment', 'kit_id', 'created_at', 'system_id')
                                ->skip($start)
    							->take($length)
                                ->get();
        // Fetch records
        $data_arr = array();

        foreach($records as $record){
            $id = $record->id;
            $position = ($record->leg == 'L' ? 'Left' : 'Right');
            $username = $record->username;
            $firstname = $record->firstname;
            $lastname = $record->lastname;
            $kit_id = $record->kit_id;
            $self_investment = $record->self_investment;
            $activation_date = $record->activation_date;
            $created_at = $record->created_at;

            $data_arr[] = array(
                "id" => $id,
                "position" => $position,
                "system_id" => $record->system_id ?? '—',
                "name" => $firstname.' '.$lastname.'<br>'.obscureAddress($username),
                "isactive" => ($kit_id == 0 ? false : true),
                "self_investment" => $self_investment,
                "activation_date" => ($activation_date == null ? '' : date("d/m-Y H:i A", strtotime($activation_date))),
                "created_at" => date("d/m-Y H:i A", strtotime($created_at))
            );
        }
        
        $response = array(
            "draw" => intval($draw),
            "recordsTotal" => $totalRecords,
            "recordsFiltered" => $totalRecordswithFilter,
            "data" => $data_arr
        );
    
        return json_encode($response);
    }

    public function getDownlineList(Request $request)
    {
      	## Read value
      	$level = $request->get('level');
      	$paidsearch = $request->get('paidsearch');
      
      	$draw = $request->get('draw');
        $start = $request->get("start");
        $length = $request->get("length"); // Rows display per page
        
        if($level > 0)
        {  
            $level_d = LevelReferral::where('member_id','=',Auth::user()->id)->where('level','=',$level)->first();
            $downlines = ($level_d == null ? '' : $level_d->downlines);
        }
        else
        {
            $downlines = LevelReferral::where('member_id', '=', Auth::user()->id)->select(DB::raw('group_concat(downlines) as downlines'))->first();
            $downlines = $downlines->downlines;
        }
    
        // Total records
        $listdownline = User::whereRaw('FIND_IN_SET(id,"'.$downlines.'")')->orderBy('created_at','desc');
        
        if(isset($paidsearch))
        {
            if($paidsearch == 1)
            {
                $listdownline = $listdownline->where('kit_id','>',0);
            }
            else if($paidsearch == 0)
            {
                $listdownline = $listdownline->where('kit_id','<=',0);
            }
        }
                      
        $totalRecords = $listdownline->count();              
        $totalRecordswithFilter = $totalRecords;
        
        $records = $listdownline->select('id', 'id as uid', 'username', 'firstname', 'lastname', 'referral_id', 'leg', 'kit_id', 'self_investment', 'activation_date', 'created_at')
                                ->with(array('referral'=>function($query){
                                        $query->select('id', 'username', 'firstname', 'lastname', 'system_id');
                                    }))
                                ->skip($start)
    							->take($length)
                                ->get(); 
        // Fetch records
        $data_arr = array();
         
        foreach($records as $record)
        { 
            $id = $record->id;
            $username = $record->username;
            $firstname = $record->firstname;
            $lastname = $record->lastname;
            $kit_id = $record->kit_id;
            $self_investment = $record->self_investment;
            $activation_date = $record->activation_date;
            $created_at = $record->created_at;
            $referral = $record->referral;
            
            $data_arr[] = array(
                "id" => $id,
                "name" => $firstname.' '.$lastname.'<br>'.obscureAddress($username),
                "isactive" => ($kit_id == 0 ? false : true),
                "self_investment" => $self_investment,
                "activation_date" => ($activation_date == null ? '' : date("d/m-Y H:i A", strtotime($activation_date))),
                "created_at" => date("d/m-Y H:i A", strtotime($created_at)),
                "referral" => ($referral == null ? '' : obscureAddress($referral->username)),
                // Sponsor column: name (or "You") + wallet of the member who referred this user
                "sponsor" => $this->sponsorCell($referral)
            );
        }
        
        $response = array(
            "draw" => intval($draw),
            "recordsTotal" => $totalRecords,
            "recordsFiltered" => $totalRecordswithFilter,
            "data" => $data_arr
        );
    
        return json_encode($response);
    }

    /** Team Level "Sponsor" cell: "You" for the logged-in member, else name + short wallet. */
    protected function sponsorCell($referral): string
    {
        if ($referral === null) {
            return '<span class="text-muted">—</span>';
        }
        $wallet = e(obscureAddress(explode('-', (string) $referral->username)[0]));
        if ((int) $referral->id === (int) Auth::user()->id) {
            return '<b>You</b><br>'.$wallet;
        }
        $name = trim(($referral->firstname ?? '').' '.($referral->lastname ?? ''));

        return ($name !== '' ? e($name).'<br>' : '').$wallet;
    }
}
