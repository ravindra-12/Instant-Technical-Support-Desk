<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use App\Http\Controllers\Controller;

class AuthController extends Controller
{
    /**
     * @OA\Post(
     * path="/api/register",
     * tags={"Authentication"},
     * summary="Register with Email & Password",
     * description="Creates a new user with email, password, and phone.",
     * @OA\RequestBody(
     * required=true,
     * @OA\JsonContent(
     * required={"name", "email", "password", "phone"},
     * @OA\Property(property="name", type="string", example="John Doe"),
     * @OA\Property(property="email", type="string", format="email", example="john@example.com"),
     * @OA\Property(property="phone", type="string", example="9876543210"),
     * @OA\Property(property="password", type="string", format="password", example="password123"),
     * @OA\Property(property="password_confirmation", type="string", example="password123")
     * )
     * ),
     * @OA\Response(
     * response=201,
     * description="User successfully registered",
     * @OA\JsonContent(
     * @OA\Property(property="success", type="boolean", example=true),
     * @OA\Property(property="message", type="string", example="User registered successfully"),
     * @OA\Property(property="data", type="object")
     * )
     * ),
     * @OA\Response(response=422, description="Validation Error")
     * )
     */
    public function register(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users',
            'phone' => 'required|string|digits:10|unique:users',
            'password' => 'required|string|min:6|confirmed', // requires password_confirmation field
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'errors' => $validator->errors()], 422);
        }

        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'phone' => $request->phone,
            'password' => Hash::make($request->password),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'User registered successfully',
            'data' => $user
        ], 201);
    }

    /**
     * @OA\Post(
     * path="/api/login",
     * tags={"Authentication"},
     * summary="Login with Email & Password",
     * description="Exchanges email and password for a JWT token.",
     * @OA\RequestBody(
     * required=true,
     * @OA\JsonContent(
     * required={"email", "password"},
     * @OA\Property(property="email", type="string", format="email", example="john@example.com"),
     * @OA\Property(property="password", type="string", format="password", example="password123")
     * )
     * ),
     * @OA\Response(
     * response=200,
     * description="Login successful",
     * @OA\JsonContent(
     * @OA\Property(property="success", type="boolean", example=true),
     * @OA\Property(property="access_token", type="string"),
     * @OA\Property(property="token_type", type="string", example="bearer"),
     * @OA\Property(property="expires_in", type="integer"),
     * @OA\Property(property="user", type="object")
     * )
     * ),
     * @OA\Response(response=401, description="Invalid Credentials")
     * )
     */
    public function login(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'email' => 'required|email',
            'password' => 'required|string|min:6',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'errors' => $validator->errors()], 422);
        }

        $credentials = $request->only('email', 'password');

        // auth('api')->attempt() takes credentials and returns a token if valid
        if (! $token = auth('api')->attempt($credentials)) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 401);
        }

        return $this->respondWithToken($token);
    }

    /**
     * @OA\Post(
     * path="/api/send-otp",
     * tags={"Authentication"},
     * summary="Send OTP to phone number",
     * @OA\RequestBody(
     * required=true,
     * @OA\JsonContent(
     * @OA\Property(property="phone", type="string", example="9876543210")
     * )
     * ),
     * @OA\Response(
     * response=200,
     * description="OTP sent successfully"
     * )
     * )
     */
    public function sendOtp(Request $request)
    {
        $request->validate([
            'phone' => 'required|digits:10'
        ]);

        $otp = rand(100000, 999999);

        // We update the user if they exist, or create a temporary record
        User::updateOrCreate(
            ['phone' => $request->phone],
            [
                'otp' => $otp,
                'expires_at' => now()->addMinutes(5)
            ]
        );

        return response()->json([
            "success" => true,
            "message" => "OTP sent successfully",
            "otp" => $otp
        ]);
    }

    /**
     * @OA\Post(
     * path="/api/verify-otp",
     * tags={"Authentication"},
     * summary="Verify OTP and login/register user",
     * @OA\RequestBody(
     * required=true,
     * @OA\JsonContent(
     * @OA\Property(property="phone", type="string", example="9876543210"),
     * @OA\Property(property="otp", type="string", example="123456")
     * )
     * ),
     * @OA\Response(
     * response=200,
     * description="Login success",
     * @OA\JsonContent(
     * @OA\Property(property="access_token", type="string"),
     * @OA\Property(property="token_type", type="string", example="bearer"),
     * @OA\Property(property="expires_in", type="integer")
     * )
     * ),
     * @OA\Response(response=401, description="Invalid OTP or Expired")
     * )
     */
    public function verifyOtp(Request $request)
    {
        $request->validate([
            'phone' => 'required|digits:10',
            'otp' => 'required|digits:6'
        ]);

        // Find the user by phone
        $user = User::where('phone', $request->phone)->first();

        // 1. Check if user/OTP exists
        if (!$user || !$user->otp) {
            return response()->json(["success" => false, "message" => "OTP request not found"], 404);
        }

        // 2. Validate OTP Match
        if ($user->otp != $request->otp) {
            return response()->json(["success" => false, "message" => "Invalid OTP"], 401);
        }

        // 3. Validate Expiration
        if ($user->expires_at < now()) {
            return response()->json(["success" => false, "message" => "OTP expired"], 401);
        }

        // 4. Clear OTP fields (Don't delete the user!)
        $user->update([
            'otp' => null,
            'expires_at' => null
        ]);

        // 5. Generate JWT Token
        // auth()->login($user) creates a token for a specific user instance
        // Explicitly use the 'api' guard
        if (! $token = auth()->guard('api')->login($user)) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        return $this->respondWithToken($token);
    }

    /**
     * @OA\Post(
     * path="/api/logout",
     * security={{"bearerAuth":{}}},
     * tags={"Authentication"},
     * summary="Logout authenticated user",
     * @OA\Response(response=200, description="Logout successful")
     * )
     */
    public function logout()
    {
        auth('api')->logout();

        return response()->json([
            "success" => true,
            "message" => "Logout successful"
        ]);
    }

    /**
     * Helper function to format the token response
     */
    protected function respondWithToken($token)
    {
        return response()->json([
            'success' => true,
            'message' => 'Login successful',
            'access_token' => $token,
            'token_type' => 'bearer',
            'expires_in' => config('jwt.ttl') * 60,
            'user' => auth('api')->user()
        ]);
    }
}
