<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Validator;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use App\Models\User;
use App\Models\CustomerService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use App\Helper\jilli;
use Illuminate\Support\Str; 
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Response;
use Laravel\Sanctum\HasApiTokens;
use Illuminate\Foundation\Auth\User as Authenticatable;
class UserController extends Controller
{
    
public function payin(Request $request)
{
    // Validate request data
    $validator = Validator::make($request->all(), [
        'userid' => 'required|exists:users,id',
        'amount' => 'required|numeric',
        'type' => 'required|in:0,1' // Assuming 'type' can only be '0' or '1'
    ]);

    $validator->stopOnFirstFailure();
    // Handle validation failure
    if ($validator->fails()) {
        return response()->json([
            'status' => "400",
            'message' => $validator->errors()->first()
        ], 200);
    }
    // Assign request data to variables
    $cash = $request->amount;
    $userid = $request->userid;
    $type = $request->type;
    
    // Generate order id (Same Format Maintained)
    $dateTime = new \DateTime('now', new \DateTimeZone('Asia/Kolkata'));
    $formattedDateTime = $dateTime->format('YmdHis');
    $rand = rand(11111, 99999);
    $orderid = $formattedDateTime . $rand;
    $datetime = now();

    // Check if the user exists
    $user = DB::table('users')->where('id', $userid)->first();

    if ($user) {
        if ($cash >= 100) {
            if ($type == '1') {
                $baseUrl = URL::to('/');
                $redirect_url = $baseUrl . "/api/checkPayment?order_id=$orderid";
                // Insert payin record using DB::table
                $inserted = DB::table('payins')->insert([
                    'user_id' => $user->id,
                    'cash' => $cash,
                    'type' => $type,
                    'order_id' => $orderid,
                    'redirect_url' => $redirect_url,
                    'status' => 1,
                    'created_at' => $datetime,
                    'updated_at' => $datetime,
                ]);

                if (!$inserted) {
                    return response()->json(['status' => "400", 'message' => 'Failed to store record in payin history!'], 200);
                }
                // Prepare data for the external API call
                $postParameter = [
                    "merchantid" => "PAYIN10015",
                    "orderid" => $orderid,
                    "amount" => $cash,
                    "name" => $user->name,
                    "email" => "test@gmail.com", // Update with the real email if needed
                    "mobile" => $user->mobile,
                    "remark" => "payIn",
                    "type" => "2",
                    "redirect_url" => $redirect_url
                ];
                // External API call using cURL
                $curl = curl_init();
                curl_setopt_array($curl, [
                    CURLOPT_URL => 'https://dashboard.kuberpay.co.in/api/v1/payin',
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_ENCODING => '',
                    CURLOPT_MAXREDIRS => 10,
                    CURLOPT_TIMEOUT => 0,
                    CURLOPT_FOLLOWLOCATION => true,
                    CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
                    CURLOPT_CUSTOMREQUEST => 'POST',
                    CURLOPT_POSTFIELDS => json_encode($postParameter),
                    CURLOPT_HTTPHEADER => [
                        'Content-Type: application/json',
                        'X-Origin-Domain: xgamblur.com',
                    ],
                ]);
                $response = curl_exec($curl);
              //  dd($response);
                curl_close($curl);
                echo $response;
            } else {
                return response()->json([
                    'status' => "400",
                    'message' => 'Invalid type value!'
                ], 200);
            }
        } else {
            return response()->json([
                'status' => "400",
                'message' => 'Minimum Deposit amount is 100 rs!'
            ], 200);
        }
    } else {
        return response()->json([
            'status' => "400",
            'message' => 'Internal error! User not found.'
        ], 400);
    }
}
	



public function checkPayment(Request $request){
    // ✅ Validate request data
    $validator = Validator::make($request->all(), [
        'order_id' => 'required|exists:payins,order_id',
    ]);

    $validator->stopOnFirstFailure();

    if ($validator->fails()) {
        return response()->json([
            'status' => 400,
            'message' => $validator->errors()->first(),
        ], 200);
    }

    $orderid = $request->order_id;
    $currentDateTime = Carbon::now()->format('Y-m-d H:i:s');

    // ✅ Fetch payment record using DB facade
    $payment = DB::table('payins')
                ->where('order_id', $orderid)
                ->where('status', 1)
                ->first();

    if (!$payment) {
        return response()->json([
            'status' => 404,
            'message' => 'Payment not found or already processed.',
        ], 200);
    }

    $userid = $payment->user_id;
    $amount = $payment->cash;

    // ✅ Fetch user details
    $user = DB::table('users')
                ->where('id', $userid)
                ->where('status', 1)
                ->first();

    if (!$user) {
        return response()->json([
            'status' => 404,
            'message' => 'User not found or inactive.',
        ], 200);
    }

    $referral_user_id = $user->referrer_id;
    $userPercentage = ($amount * 10) / 100;
    $secondPercentage = ($amount * 5) / 100;
    $final_amt = $amount + $secondPercentage;

    if ($user->first_recharge == '1') {
        DB::table('users')
            ->where('id', $userid)
            ->update([
                'wallet' => DB::raw("wallet + $amount + $userPercentage"),
                'recharge' => DB::raw("recharge + $amount + $userPercentage"),
                'first_recharge' => 0,
            ]);

        if ($referral_user_id) {
            DB::table('users')
                ->where('id', $referral_user_id)
                ->update([
                    'wallet' => DB::raw("wallet + $userPercentage"),
                    'recharge' => DB::raw("recharge + $userPercentage"),
                ]);

            DB::table('wallet_histories')->insert([
                'user_id' => $referral_user_id,
                'amount' => $userPercentage,
                'type_id' => 6,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    } else {
        DB::table('users')
            ->where('id', $userid)
            ->update([
                'wallet' => DB::raw("wallet + $final_amt"),
                'recharge' => DB::raw("recharge + $final_amt"),
            ]);

        if ($referral_user_id) {
            DB::table('users')
                ->where('id', $referral_user_id)
                ->update([
                    'wallet' => DB::raw("wallet + $secondPercentage"),
                    'recharge' => DB::raw("recharge + $secondPercentage"),
                ]);

            DB::table('wallet_histories')->insert([
                'user_id' => $referral_user_id,
                'amount' => $secondPercentage,
                'type_id' => 6,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    // ✅ Payment status update using DB facade
    DB::table('payins')
        ->where('order_id', $orderid)
        ->update(['status' => 2]);

    return redirect()->route('payin.successfully');
}

    public function redirect_success(){
            return view('success');
        }
        
        
   private function generateUniqueCode()
    {
        do {
            $code = Str::upper(Str::random(2)) . rand(0, 9) . Str::upper(Str::random(2)) . rand(0, 9);
        } while (User::where('referral_code', $code)->exists());
        return $code;
    }
    
    //  public function register(Request $request){
    //       $validator = Validator::make($request->all(), [
    //          'mobile' => 'required|unique:users,mobile',
    //          'email' => 'required|email|unique:users,email',
    //          'password' => 'required|regex:/^\d{6,}$/',
    //          'confirm_password' => 'required|same:password',
    //     ]);
    
    //     $validator->stopOnFirstFailure();
    //     if($validator->fails()){
    //          $response = [
    //                         'status' => 400,
    //                         'message' => $validator->errors()->first()
    //                       ]; 
    //         return response()->json($response, 200);
    //     }
    //          $hashedPassword = $request->password;
         
    //      do{
    //       $u_id = rand(1000, 9999);
    //       $exists = DB::table('users')->where('u_id', $u_id)->exists();
    //     } while ($exists);
        
    //      $inserted = DB::table('users')->insert([
    //          'mobile' => $request->mobile,
    //          'email' => $request->email,
    //          'password' => $hashedPassword,
    //          'u_id' => $u_id,
    //          'referral_code' => $request->invite_code,
    //      ]);
     
    //      if ($inserted) {
    //          $response = [
    //              'message' => 'Registered successfully ',
    //              'status' => 200
                 
    //          ];
    //      } else {
    //          $response = [
    //              'message' => 'Failed to insert record',
    //              'status' => 400,
    //              'data' => []
    //          ];
    //      }
    //      return response()->json($response);
    //  }

    //  public function register(Request $request){
    //       $validator = Validator::make($request->all(), [
    //          'mobile' => 'required|unique:users,mobile',
    //          'email' => 'required|email|unique:users,email',
    //          'password' => 'required|regex:/^\d{6,}$/',
    //          'confirm_password' => 'required|same:password',
    //     ]);
    
    //     $validator->stopOnFirstFailure();
    //     if($validator->fails()){
    //          $response = [
    //                         'status' => 400,
    //                         'message' => $validator->errors()->first()
    //                       ]; 
    //         return response()->json($response, 200);
    //     }
    //          $hashedPassword = $request->password;
         
    //      do{
    //       $u_id = rand(1000, 9999);
    //       $exists = DB::table('users')->where('u_id', $u_id)->exists();
    //     } while ($exists);
        
    //      $inserted = DB::table('users')->insert([
    //          'mobile' => $request->mobile,
    //          'email' => $request->email,
    //          'password' => $hashedPassword,
    //          'u_id' => $u_id,
    //          'referral_code' => $request->invite_code,
    //      ]);
     
    //      if ($inserted) {
    //          $response = [
    //              'message' => 'Registered successfully ',
    //              'status' => 200
                 
    //          ];
    //      } else {
    //          $response = [
    //              'message' => 'Failed to insert record',
    //              'status' => 400,
    //              'data' => []
    //          ];
    //      }
    //      return response()->json($response);
    //  }
    
public function register(Request $request){
    // dd($request->all());
    $referrerId = null; 
    $referrer_bonus = 0; 
    $currentDate = Carbon::now('Asia/Kolkata')->format('Y-m-d h:i:s');

    $validator = Validator::make($request->all(), [
        'email' => 'required|email|unique:users,email',
        'mobile' => 'required|numeric|digits:10|unique:users,mobile',
        'password' => 'required|regex:/^\d{6,}$/',
        'confirm_password' => 'required|same:password',
    ]);

    if ($validator->fails()) {
        return response()->json([
            'status' => 400,
            'message' => $validator->errors()->first()
        ], 200);
    }

    $unique_code = $this->generateUniqueCode();

    if ($request->has('referral_code')) {
        $referrer = User::where('referral_code', $request->referral_code)->first();
        if ($referrer) {
            $referrerId = $referrer->id;
        }
    }

    if($referrerId){
        $referrer_bonus = DB::table('app_noti_ref_bobus')->where('id', 1)->value('bonus');
        DB::table('users')->where('id', $referrerId)->increment('bonus', $referrer_bonus);
        DB::table('wallet_histories')->insert([
            "user_id" => $referrerId,
            "amount" => $referrer_bonus,
            "type_id" => 8,
            "description" => "Referral Bonus",
            "created_at" => $currentDate,
        ]);
    }else{
        $referrerId = null; 
    }

    // Generate random username and UID
    $randomName = 'User_' . strtoupper(Str::random(5));
    $email = $request->email;
    $mobile = $request->mobile;
    $baseUrl = URL::to('/');
    $uid = $this->generateSecureRandomString(6);

    $data = [
        'name' => $randomName,
        'u_id' => $uid,
        'mobile' => $mobile,
        'password' => bcrypt($request->password), // Always hash password
        'image' => $baseUrl . "/image/download.png",
        'status' => 1,
        'referral_code' => $unique_code,
        'referrer_id' => $referrerId,
        'bonus' => $referrer_bonus,
        'wallet' => 0.00,
        'email' => $email
    ];

    // If referral code exists, update referrer_id
    if ($request->has('referral_code')) {
        $referrer = User::where('referral_code', $request->referral_code)->first();
        if ($referrer) {
            $data['referrer_id'] = $referrer->id;
        }
    }

    // Create user locally since Jilli API is commented
    $user = User::create($data);
    $userId = $user->id;

    // Optional: add referral bonus to new user
    if($referrerId){
        DB::table('wallet_histories')->insert([
            "user_id" => $userId,
            "amount" => $referrer_bonus,
            "type_id" => 8,
            "description" => "Referral Bonus",
            "created_at" => $currentDate,
        ]);  
    }

    // Return response
    return response()->json([
        'status' => 200,
        'user_id' => $userId,
        'message' => 'Registration successful',
        'data' => [
            'userId' => $user->id,
            'token' => $user->createToken('UserApp')->plainTextToken
        ],

        /* ===============================================
           JILLI API REGISTRATION BLOCK (COMMENTED)
           ===============================================

        // $manager_key = 'FEGIScSYS3cMy';
        // $apiUrl = 'https://api.gamebridge.co.in/seller/v1/get-newjilli-game-registration';
        // $authorizationtoken='1740119423505';
        // $headers = [
        //     'Authorization' => 'Bearer ' . $manager_key,
        //     'Content-Type'  => 'application/json',
        //     'authorizationtoken' => 'Bearer '.$authorizationtoken
        // ];
        // $requestData = json_encode(['mobile' => $mobile]);
        // $payload = ['payload' => base64_encode($requestData)];

        // try{
        //     // Make API request Jilli
        //     $response = Http::withHeaders($headers)->post($apiUrl, $payload);
        //     $apiResponse = json_decode($response->body());

        //     // Log the full response
        //     Log::info('Jilli API Response:', ['response' => $response->body()]);

        //     if($response->successful() && isset($apiResponse->accountNo)) {
        //         $data['accountNo'] = $apiResponse->accountNo;
        //         ...
        //     }

        // } catch(\Exception $e) {
        //     Log::error('API Error:', ['error' => $e->getMessage()]);
        // }
        =============================================== */

    ], 200);
}

 
 
   public function login(Request $request) {
    $validator = Validator::make($request->all(), [
        'password' => 'required'
    ])->stopOnFirstFailure();
    
    if ($validator->fails()) {
        return response()->json([
            'status' => 400,
            'message' => $validator->errors()->first()
        ], 200);
    }
    
    if (!$request->has('email') && !$request->has('mobile')) {
        return response()->json([
            'status' => 400,
            'message' => 'Either email or mobile is required'
        ], 200);
    }
    
    if ($request->has('mobile')) {
        $findMobile = DB::table('users')->where('mobile', $request->mobile)->first();
        
        if (!$findMobile) {
            return response()->json([
                'status' => 400,
                'message' => 'Mobile is not registered'
            ], 200);
        }
    }
     if ($request->has('email')) {
        $findemail = DB::table('users')->where('email', $request->email)->first();
        
        if (!$findemail) {
            return response()->json([
                'status' => 400,
                'message' => 'Email is not registered'
            ], 200);
        }
    }
    $user = DB::table('users')
        ->where(function ($query) use ($request) {
            if ($request->has('email')) {
                $query->where('email', $request->email);
            }
            if ($request->has('mobile')) {
                $query->orWhere('mobile', $request->mobile);
            }
        })
        ->first();
    
       if ($user && $user->password === $request->password) {
        if ($user->status == 1) {
            return response()->json([
                'status' => 200,
                'message' => 'Login successful',
                'user_id' => $user->id
            ], 200);
        } else {
            return response()->json([
                'status' => 403, // Forbidden Status Code
                'message' => 'Your account is disabled. Contact admin.'
            ], 200);
        }
    } else {
        return response()->json([
            'status' => 400,
            'message' => 'Invalid credentials'
        ], 200);
    }

}

   public function profile($id) {
    $currentDate = Carbon::now('Asia/Kolkata')->format('Y-m-d h:i:s');
    $withdrawalcharges = DB::table('withdrawal_charges')->where('id', 1)->value('charges');
    // Fetch user details
    $user = DB::table('users')->where('id', $id)->first();

    // Check if user exists
    if (!$user) {
        return response()->json([
            'status' => 400,
            'message' => 'User not found'
        ], 200);
    }

    // Convert wallet and bonus to numeric
    $walletAmount = (float) $user->wallet;
    $bonusAmount = (float) $user->bonus;
    $updatedWallet = $walletAmount + $bonusAmount;
    $user->wallet = (string) $updatedWallet; // Keeping it as string to match original format
    $thirdPartyWallet = (float) $user->third_party_wallet;
    $user->totalBalance = $updatedWallet + $thirdPartyWallet;
    $user = (array) $user;
    return response()->json([
        'status' => 200,
        'message' => 'Profile retrieved successfully',
        'aviator_link' => "https://aviatorudaan.com/",
        'aviator_event_name' => "xgameaviator",
        'apk_link'=>"https://admin.xgamblur.com/xgamblur.apk",
        'charges' => $withdrawalcharges,
        'data' => $user
    ], 200);
}

     public function updateprofile(Request $request){
          if($request->name){
               $name = $request->name;
               $updated = DB::table('users')->where('id', $request->id)->update([
               'name' => $request->name,
          ]);
          }
          if($request->image_id){
              $image_id = $request->image_id;
              $fetchimage = DB::table('all_images')->where('id', $image_id)->select('image')->first();
              $findimage = $updateData['image'] = $fetchimage->image;
              $updated = DB::table('users')->where('id', $request->id)->update([
              'image' => $findimage,
          ]);
          }
          if($request->name && $request->image_id){
              $updated = DB::table('users')->where('id', $request->id)->update([
              'name' => $request->name,
              'image' => $findimage,
              'updated_at' => now()
          ]);
          }
          if($updated){
          return response()->json([
                'status' => 200,
                'message' => "Updated successfully"
            ], 200);
        }else{
            return response()->json([
                'status' => 400,
                'message' => 'No changes made or user not found'
            ], 200);
        }
    }
     public function allimage(){
           $data = DB::table('all_images')->select('id', 'image')->get();
            return response()->json([
            'status' => 200,
            'message' => 'Images retrieved successfully',
            'data' => $data
        ], 200);
        
    }
     public function editpassword(Request $request){
           $validator = Validator::make($request->all(),[
             'login_password' => 'required|regex:/^\d{6,}$/',
             'new_password' =>  'required|regex:/^\d{6,}$/',
             'confirm_password' => 'required|same:new_password',
            ]);
            $validator->stopOnFirstFailure();
            if($validator->fails()){
                 $response = [
                                'status' => 400,
                                'message' => $validator->errors()->first()
                              ]; 
                return response()->json($response, 200);
            }
            $data = DB::table('users')->where('id', $request->id)->first();
            $oldpassword = $data->password ;
            $loginpassword = $request->login_password;
            if($oldpassword === $loginpassword){
               $updated = DB::table('users')->where('id', $request->id )->update([
                'password' => $request->new_password
                ]); 
                if($updated){
                   return response()->json([
                        'status' => 200,
                        'message' => "Updated password successfully"
                    ], 200); 
                }
            }else{
                 return response()->json([
                        'status' => 400,
                        'message' => 'Please enter currect password'
                    ], 200);
            }
  }
     public function notification(){
              $notification = DB::table('notifications')->get();
             if($notification){
                return response()->json([
                  'status' => 200,
                  'data' => $notification
                ]);  
             }else{
                 return response()->json([
                  'status' => 400,
                  'data' => []
                ]); 
             }
         
    }
     public function about_us($type){
            $data = DB::table('settings')->where('id', $type)->first();
            if($data){
                return response()->json([
                    'status' => 200,
                    'data' => $data
                    ]);
            }else{
                return response()->json([
                    'status' => 200,
                    'data' => []
                    ]); 
            }
    }
     public function giftcards(Request $request){
            $currentDate = Carbon::now('Asia/Kolkata')->format('Y-m-d h:i:s');
            $validator = Validator::make($request->all(),[
                'code' => 'required',
            ])->stopOnFirstFailure();
            if($validator->fails()){
                return response()->json([
                    'status' => 400,
                    'message' => $validator->errors()->first()
                ], 200);
            } 
           $user_id = $request->id;
           $code = $request->code;
           $fetch = DB::table('gift_cards')->where('code', $code)->first();
           if($fetch){
                $amount = $fetch->amount;
                $number_people = $fetch->number_people;
                $availed_num = $fetch->availed_num;
           }else{
              return response()->json([
                       'status' => 200,
                       'message' => 'Code not valid for gift'
                   ], 200); 
           }
          $check_claims = DB::table('gift_claims')->where('gift_code', $code)->where('userid', $user_id)->first();
          if($check_claims){
             return response()->json([
                       'status' => 400,
                       'message' => 'Already claimed'
                   ], 200);  
            }
           if(($number_people == $availed_num)){
               return response()->json([
                    'status' => 400,
                    'message' => 'Finished for now, try again next time!'
                ], 200);
           }else{
               $luck = DB::table('users')->where('id', $user_id)->increment('third_party_wallet', $amount);
               $luck = DB::table('gift_cards')->where('code', $code)->increment('availed_num', 1);
               $wallet_histories = DB::table('wallet_histories')->insert([
                   "user_id" =>$user_id,
                   "amount" => $amount,
                   "type_id" => 5,
                   "description" => "Gift Claim",
                   "created_at" => $currentDate
                   ]);
               $history = DB::table('gift_claims')->insert([
                    'userid' => $user_id,  
                    'gift_code' => $code, 
                    'amount' => $amount, 
                    'status' => 1, 
                    'created_at' =>$currentDate, 
                    ]);
                    if($history){
                      return response()->json([
                       'status' => 200,
                       'message' => 'Gift successfully claimed'
                   ], 200);  
                }
           }
        }
     public function Gifthistory($userid){
             $priview = DB::table('gift_claims')->select('amount','gift_code','created_at')->where('userid', $userid)->get();
             if($priview->isNotEmpty()){
                 return response()->json([
                     'status' => 200,
                     'data' => $priview
                     ],200);
             }else{
                 return response()->json([
                     'status' =>  400,
                     'data' =>  []
                     ],200);
             }
    }
        public function customer_service(){
        // Using the CustomerService model to fetch the data
        $customerService =CustomerService::where('id', 1)
            ->where('status', 1)
            ->select('name', 'Image', 'link')
            ->get();
    
        if ($customerService->isNotEmpty()) {
            $response = [
                'message' => 'Successfully',
                'status' => 200,
                'data' => $customerService
            ];
            
            return response()->json($response);
        } else {
            return response()->json([
                'message' => 'No record found',
                'status' => 400,
                'data' => []
            ], 400);
        }
    }
     public function feedback(Request $request){
           $currentDate = Carbon::now('Asia/Kolkata')->format('Y-m-d h:i:s');
           $validator = Validator::make($request->all(),[
             'feedback' => 'required',
            ]);
            $validator->stopOnFirstFailure();
            if($validator->fails()){
                 $response = [
                                'status' => 400,
                                'message' => $validator->errors()->first()
                              ]; 
                return response()->json($response, 200);
            }
          $feedback = DB::table('feedback')->insert([
              'description' => $request->feedback,
              'userid' => $request->userid,
              'status' => 1,
              'created_at' => $currentDate
              ]);
            if($feedback){
                return response()->json([
                    'status' => 200,
                    'message' => "Feedback submitted successfully"
                    ],200);
            }else{
                return response()->json([
                    'status' => 400,
                    'message' => "Failed to submit feedback"
                    ],200);
            }
        }
     public function wallettransfer($userid){
           $select = DB::table('users')->where('id', $userid)->first();
           $current_third_party_wallet = $select->third_party_wallet;
           if($current_third_party_wallet == 0){
              return response()->json([
                    'status' => 400,
                    'message' => "Insufficient balance"
                    ],200); 
           }
           $decrement = DB::table('users')->where('id', $userid)->decrement('third_party_wallet', $current_third_party_wallet);
           $increment = DB::table('users')->where('id', $userid)->increment('wallet', $current_third_party_wallet);
           if($increment){
              return response()->json([
                    'status' => 200,
                    'message' => "Transfer successfully"
                    ],200); 
           }else{
               return response()->json([
                    'status' => 400,
                    'message' => "Transfer Failed"
                    ],200); 
           }
       }
     public function bankname(){
           $data = DB::table('banks_name')->get();
           if($data){
               return response()->json([
                   "status" => 200,
                   "data" => $data
                   ],200);
           }else{
               return response()->json([
                   "status" => 400,
                   "data" => "No bank found"
                   ],200);
           }
       }
     public function addbank(Request $request){
            $currentDate = Carbon::now('Asia/Kolkata')->format('Y-m-d h:i:s');
            $validator = Validator::make($request->all(),[
                'bankname'    => 'required|string|max:255',
                'holdername'  => 'required|string|max:255',
                'accountnum'  => 'required|numeric|digits_between:5,20',
                'phone'       => 'required|numeric|digits:10',
                'mail'        => 'required|email|max:255',
                'ifsc'        => 'required',
            ])->stopOnFirstFailure();
            if($validator->fails()){
                return response()->json([
                    'status' => 400,
                    'message' => $validator->errors()->first()
                ], 200);
            }
            $check = DB::table('bank_details')->where('userid', $request->userid)->first();
            if(!$check){
                $result = DB::table('bank_details')->insert([
                    "userid"      => $request->userid,
                    "bank_name"   => $request->bankname,
                    "name"        => $request->holdername,
                    "account_num" => $request->accountnum,
                    "phone_no" => $request->phone,
                    "email" => $request->mail,
                    "ifsc_code"   => $request->ifsc,
                    "created_at"  => $currentDate
                ]);
                if($result){
                 return response()->json([
                    'status' => 200,
                    'message' => "Bank add successfully"
                 ], 200);   
                }
            }else{
                $update = DB::table('bank_details')->where('userid', $request->userid)->update([
                    "userid"      => $request->userid,
                    "bank_name"   => $request->bankname,
                    "name"        => $request->holdername,
                    "account_num" => $request->accountnum,
                    "phone_no" => $request->phone,
                    "email" => $request->mail,
                    "ifsc_code"   => $request->ifsc,
                    "created_at"  => $currentDate 
               ]);
               if($update){
                 return response()->json([
                    'status' => 200,
                    'message' => "Bank update successfully"
                 ], 200);   
               }
            }
        
       }
     public function viewbank($userid){
           $fetch = DB::table('bank_details')->where('userid', $userid)->first();
           if($fetch){
               return response()->json([
                   "status" => 200,
                   "data" => $fetch
                   ],200);
           }else{
               return response()->json([
                   "status" => 400,
                   "data" => []
                   ],200); 
           }
       }

     public function getPaymentLimits(){
           $data = DB::table('payment_limits')->get();

           $datass=[];
           foreach($data as $find){
              $datass[$find->name] = $find->amount;
           }
            if($data){
               return response()->json([
                   "status"  => 200,
                   "data"  => $datass
                   ],200);
           }else{
              return response()->json([
                   "status"  => 200,
                   "data"  => []
                   ],400);
           }
       }

     
   public function withdrawal(Request $request)
{
    do {
        $orderNumber = time() . rand(1000000, 9999999);
        $exists = DB::table('withdraws')->where('order_id', $orderNumber)->exists();
    } while ($exists);

    $currentDate = Carbon::now('Asia/Kolkata');
    $usdt = $request->usdt_amount;
    $validator = Validator::make($request->all(), [
        'amount' => 'required|numeric',
        'userid' => 'required|integer',
        'type' => 'required|integer',
    ])->stopOnFirstFailure();
    if ($validator->fails()) {
        return response()->json([
            'status' => 400,
            'message' => $validator->errors()->first()
        ], 200);
    }
    $charges = DB::table('withdrawal_charges')->where('id', 1)->value('charges');
    $payable_amt = $request->amount - ($request->amount * $charges / 100);
    $payable_usdt = $usdt - ($usdt * $charges / 100);
    if ($request->type == 2) {  // HERE USDT WITHDRAW FOR TYPE == 2
        $check = DB::table('user_usdt_address')->where('userid', $request->userid)->first();
        if ($check){
            $account_id = $check->id;
            $fetch = DB::table('users')->where('id', $request->userid)->first();
            $available_amount = $fetch->wallet;
            $available_win_amount = $fetch->winning_wallet;
            $mobile = $fetch->mobile;
            if ($request->amount <= $available_amount && $request->amount <= $available_win_amount) {
                DB::table('users')->where('id', $request->userid)->decrement('wallet', $request->amount);
                DB::table('withdraws')->insert([
                    "user_id" => $request->userid,
                    "account_id" => $account_id,
                    "amount" => $request->amount,
                    "final_payable_amt" => $payable_amt,
                    "final_payable_usdt" => $payable_usdt,
                    "usdt_amount" => $usdt,
                    "mobile" => $mobile,
                    "type" => $request->type,
                    "order_id" => $orderNumber,
                    "status" => 1,
                    "created_at" => $currentDate
                ]);
                
                DB::table('wallet_histories')->insert([
                    "user_id" => $request->userid,
                    "amount" => $payable_usdt,
                    "type_id" => 3,
                    "description" => "Withdraw",
                    "created_at" => $currentDate,
                ]);

                return response()->json([
                    'status' => 200,
                    'message' => "Withdrawal successfully"
                ], 200);
            } else {
                return response()->json([
                    'status' => 400,
                    'message' => "Insufficient balance"
                ], 200);
            }
        } else {
            return response()->json([
                'status' => 400,
                'message' => "First add USDT details"
            ], 200);
        }
    }

    if ($request->type == 1){
        $check = DB::table('bank_details')->where('userid', $request->userid)->first();
        if ($check) {
            $account_id = $check->id;
            $fetch = DB::table('users')->where('id', $request->userid)->first();
            $minamount = DB::table('business_settings')->where('id', 15)->value('longtext');
            $maxamount = DB::table('business_settings')->where('id', 16)->value('longtext');
            if($request->amount < $minamount){
                return response()->json([
                    'status' => 400,
                    'message' => "Minimum withdrawal amount is $minamount"
                ], 200); 
            }
            if($maxamount < $request->amount){
                return response()->json([
                    'status' => 400,
                    'message' => "Maximum withdrawal amount is $maxamount"
                ], 200); 
            }
            $available_amount = $fetch->wallet;
            $available_win_amount = $fetch->winning_wallet;
            $mobile = $fetch->mobile;
            if ($request->amount <= $available_amount && $request->amount <= $available_win_amount) {
                DB::table('users')->where('id', $request->userid)->decrement('wallet', $request->amount);
                DB::table('withdraws')->insert([
                    "user_id" => $request->userid,
                    "account_id" => $account_id,
                    "amount" => $request->amount,
                    "final_payable_amt" => $payable_amt,
                    "mobile" => $mobile,
                    "type" => $request->type,
                    "order_id" => $orderNumber,
                    "status" => 1,
                    "created_at" => $currentDate
                ]);

                DB::table('wallet_histories')->insert([
                    "user_id" => $request->userid,
                    "amount" => $request->amount,
                    "type_id" => 3,
                    "description" => "Withdraw",
                    "created_at" => $currentDate,
                ]);
                return response()->json([
                    'status' => 200,
                    'message' => "Withdrawal successfully"
                ], 200);
            } else {
                return response()->json([
                    'status' => 400,
                    'message' => "Insufficient balance"
                ], 200);
            }
        } else {
            return response()->json([
                'status' => 400,
                'message' => "First add bank details"
            ], 200);
        }
    }
}



     public function withdrawalhistory(Request $request){
            $query = DB::table('withdraws')
                ->where('user_id', $request->userid)
                ->select('amount', 'type', 'status','usdt_amount', 'created_at','reason', 'order_id');
            if ($request->status) {
                $query->where('status', $request->status);
            }
             if ($request->type) {
                $query->where('type', $request->type);
            }
            if ($request->date) {
                $query->whereDate('created_at', '=', $request->date);
            }
            $query->orderBy('created_at', 'desc');
            $result = $query->get();
            if ($result->isEmpty()) {
                return response()->json([
                    "status" => 400,
                    "data" => []
                ], 200);
            }
            return response()->json([
                "status" => 200,
                "data" => $result
            ], 200);
        }

     public function payinghistory(Request $request){
            $query = DB::table('payins')
                ->where('user_id', $request->userid)
                ->select('cash', 'usdt_amount', 'order_id', 'status', 'created_at', 'type');
            if ($request->status){
                $query->where('status', $request->status);
            }
            if($request->type ==0){
                $query->where('type', $request->type);
            }
            if($request->date) {
                $query->whereDate('created_at', '=', $request->date);
            }
            $query->orderBy('created_at', 'desc');
            $result = $query->get();
            if ($result->isEmpty()) {
                return response()->json([
                    "status" => 400,
                    "data" => []
                ], 200);
            }
            return response()->json([
                "status" => 200,
                "data" => $result
            ], 200);
        }
     public function TransactionType(){
         $type = DB::table('types')->select('id', 'name')->where('status', 1)->get();
          if($type){
              return response()->json([
                  "status" => 200,
                  "data" => $type
                  ],200);
          }else{
             return response()->json([
                 "status" => 400,
                 "status" => []
                 ],200);  
          }
      }
     public function walletHistories(Request $request){
        $query = DB::table('wallet_histories')
                ->where('user_id', $request->userid)
                ->select('amount','description','created_at');
            if ($request->type_id){
                $query->where('type_id', $request->type_id);
            }    
            if ($request->date) {
                $query->whereDate('created_at', '=', $request->date);
            }
            $query->orderBy('created_at', 'desc');
            $result = $query->get();
            if ($result->isEmpty()){
                return response()->json([
                    "status" => 400,
                    "data" => []
                ], 200);
            }
            return response()->json([
                "status" => 200,
                "data" => $result
            ], 200);
     }
   
     
     private function generateSecureRandomString($length = 8){
	//$characters = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ'; // Only uppercase letters
        $characters = '0123456789'; // You can expand this to include more characters if needed.
        $randomString = '';
    // Loop to generate the random string
        for ($i = 0; $i < $length; $i++) {
            $randomString .= $characters[random_int(0, strlen($characters) - 1)];
        }
        return $randomString;
    }
    
    public function notifications(){
    $data = DB::table('app_noti_ref_bobus')->get();

    if ($data->isNotEmpty()) {
        return response()->json([
            "status" => 200,
            "data" => $data
        ], 200);
    }

    return response()->json([
        "status" => 400,
        "message" => "No notifications found"
    ], 200);
}
    
   public function banner(){
    
    $data = DB::table('sliders')->get();
    if ($data) {
        return response()->json([
            "status" => 200,
            "data" => $data,
        ], 200);
    } else {
        return response()->json([
            "status" => 200,
            "data" => [],
        ], 200);
    }
}



    public function userwithdraw(Request $request)
{
    $now = Carbon::now('Asia/Kolkata')->format('Y-m-d H:i:s');

    $validator = Validator::make($request->all(), [
        'user_id' => 'required',
        'account_id' => 'required',
        'type' => 'required',
        'amount' => 'required|numeric',
    ]);

    $validator->stopOnFirstFailure();
    
    if ($validator->fails()) {
        $response = [
            'status' => 400,
            'message' => $validator->errors()->first()
        ]; 
        
        return response()->json($response, 200);
    }

    $userid = $request->input('user_id');
    $accountid = $request->input('account_id');
    $amount = $request->input('amount');
    $type = $request->input('type');
    
    // Define the minimum and maximum amounts based on the type
    if ($type == 0) {
        $minAmount = 110;
        $maxAmount = 25000;
    } elseif ($type == 1) {
        $minAmount = 100;
        $maxAmount = 25000;
    } else {
        $response = [
            'status' => 400,
            'message' => 'Invalid withdrawal type!'
        ];
        return response()->json($response, 200);
    }

    if ($amount < $minAmount || $amount > $maxAmount) {
        $response = [
            'status' => 400,
            'message' => "The minimum withdraw for this type is $minAmount and maximum withdraw is $maxAmount."
        ];
        return response()->json($response, 200);
    }

    $date = date('YmdHis');
    $rand = rand(11111, 99999);
    $orderid = $date . $rand;

    if ($amount >= $minAmount && $amount <= $maxAmount) {
        $wallet = DB::select("SELECT wallet, first_recharge FROM users WHERE id=$userid");
        $user_wallet = $wallet[0]->wallet;
        $first_recharge = $wallet[0]->first_recharge;

        if ($type == 1) {
            $usdtAmount = $amount * 92;
        } else {
            $usdtAmount = $amount;
        }

        if ($user_wallet >= $amount) {
            if ($first_recharge == 0) {
                $data = DB::table('withdraws')->insert([
                    'user_id' => $userid,
                    'amount' => $usdtAmount,
                    'actual_amount' => $amount,
                    'account_id' => $accountid,
                    'type' => $type,
                    'order_id' => $orderid,
                    'status' => 1,
                    'typeimage' => "https://root.globalbet24.live/uploads/fastpay_image.png",
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                DB::select("UPDATE users SET wallet = wallet - $amount WHERE id = $userid");

                if ($data) {
                    $response = [
                        'status' => 200,
                        'message' => 'Withdraw request successful!'
                    ];
                    return response()->json($response, 200);
                } else {
                    $response = [
                        'status' => 400,
                        'message' => 'Internal error!'
                    ];
                    return response()->json($response, 400);
                }
            } else {
                $response = [
                    'status' => 400,
                    'message' => 'First recharge is mandatory!'
                ];
                return response()->json($response, 400);
            }
        } else {
            $response = [
                'status' => 400,
                'message' => 'Insufficient balance!'
            ];
            return response()->json($response, 200);
        }
    } else {
        $response = [
            'status' => 400,
            'message' => 'Invalid amount! Please check the minimum and maximum withdrawal limits.'
        ];
        return response()->json($response, 200);
    }
}

        
}



