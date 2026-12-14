<?php

namespace App\Http\Controllers\api;

use App\Http\Controllers\Controller;
use App\Models\usuario;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class AutenticacionController extends Controller
{
    protected function allowedEmailDomainRule(): callable
    {
        return function (string $attribute, mixed $value, \Closure $fail): void {
            $email = strtolower(trim((string) $value));

            if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $fail('El correo electrónico no es válido.');

                return;
            }

            $domain = substr($email, strrpos($email, '@') + 1);
            $allowedDomains = ['gmail.com', 'hotmail.com', 'outlook.com', 'sena.edu.co'];

            if (! in_array($domain, $allowedDomains, true)) {
                $fail('Solo se permite correos de los siguientes dominios: @gmail.com, @hotmail.com, @outlook.com, @sena.edu.co.');
            }
        };
    }

    public function registro(Request $request)
    {
        $request->validate([
            'Nombre' => 'required|string|max:255',
            'correo' => ['required', 'string', 'email', 'max:255', 'unique:Usuario,correo', $this->allowedEmailDomainRule()],
            'telefono' => 'required|string|max:45',
            'contrasenha' => 'required|string|min:6',
            'terminos_aceptados' => 'required|accepted',
        ], [
            'terminos_aceptados.required' => 'Debes aceptar los términos y condiciones.',
            'terminos_aceptados.accepted' => 'Debes aceptar los términos y condiciones.',
        ]);

        $user = usuario::create([
            'Nombre' => $request->Nombre,
            'correo' => $request->correo,
            'telefono' => $request->telefono,
            'contrasenha' => Hash::make($request->contrasenha),
            'Roles_IDRol' => 3,
            'terminos_aceptados' => true,
        ]);

        $token = $user->createToken('book_cut_api')->plainTextToken;

        return response()->json([
            'result' => 'ok',
            'message' => 'Usuario registrado exitosamente',
            'user' => $user,
            'token' => $token,
        ], 201);
    }

    public function login(Request $request)
    {

        $request->validate([
            'correo' => 'required|string|email',
            'contrasenha' => 'required|string',
        ]);

        $user = usuario::where('correo', $request->correo)->first();

        // hola $users = usuario::all();

        /*return response()->json([
            'result' => 'ok',
            'message' => 'Usuario autenticado exitosamente',
            'user' => $users
        ], 200);*/

        if (! $user) {
            return response()->json(['result' => 'error', 'message' => 'Credenciales inválidas'], 401);
        }

        if ($request->contrasenha !== $user->contrasenha && ! Hash::check($request->contrasenha, $user->contrasenha)) {
            return response()->json(['result' => 'error', 'message' => 'Credenciales inválidas'], 401);
        }

        if ($user->tokens()->exists() && $user->tokens()->where('name', 'book_cut_api')->exists()) {
            $user->tokens()->where('name', 'book_cut_api')->delete();
        }

        $token = $user->createToken('book_cut_api')->plainTextToken;

        return response()->json([
            'result' => 'ok',
            'message' => 'Usuario autenticado exitosamente',
            'user' => $user,
            'token' => $token,
        ], 200);
    }

    public function logout(Request $request)
    {

        $request->user()->currentAccessToken()->delete();

        return response()->json(['result' => 'ok', 'message' => 'Sesión cerrada exitosamente'], 200);
    }

    public function forgotPassword(Request $request)
    {
        $request->validate(['correo' => 'required|email']);

        $user = usuario::where('correo', $request->correo)->first();

        if ($user) {
            $token = Str::random(64);
            DB::table('password_reset_tokens')->updateOrInsert(
                ['email' => $user->correo],
                ['token' => Hash::make($token), 'created_at' => now()]
            );

            $url = rtrim(config('app.frontend_url'), '/').'/#/restablecer?token='.$token.'&correo='.urlencode($user->correo);

            Mail::raw("Hola {$user->Nombre},\n\nRestablece tu contraseña aquí (válido 60 min):\n$url\n\nSi no fuiste tú, ignora este correo.", function ($m) use ($user) {
                $m->to($user->correo)->subject('Restablecer contraseña - Book&Cut');
            });
        }

        return response()->json([
            'result' => 'ok',
            'message' => 'Si el correo está registrado, recibirás un enlace para cambiar tu contraseña. Revisa también la carpeta de spam.',
        ]);

    }

    public function resetPassword(Request $request)
    {
        $request->validate([
            'correo' => 'required|email',
            'token' => 'required|string',
            'contrasenha' => 'required|string|min:6|confirmed',
        ]);

        $row = DB::table('password_reset_tokens')->where('email', $request->correo)->first();

        if (
            ! $row
            || ! Hash::check($request->token, $row->token)
            || now()->greaterThan(Carbon::parse($row->created_at)->addMinutes(60))
        ) {
            return response()->json(['result' => 'error', 'message' => 'Enlace invalido o ya expiro'], 422);
        }

        $user = usuario::where('correo', $request->correo)->firstOrFail();
        $user->contrasenha = Hash::make($request->contrasenha);
        $user->save();

        DB::table('password_reset_tokens')->where('email', $request->correo)->delete();

        return response()->json(['result' => 'ok', 'message' => 'Contraseña restablecida exitosamente'], 200);
    }

    public function sendRegisterCode(Request $request)
    {
        $request->validate([
            'Nombre' => 'required|string|max:255',
            'correo' => ['required', 'string', 'email', 'max:255', 'unique:Usuario,correo', $this->allowedEmailDomainRule()],
            'telefono' => 'required|string|max:45',
            'contrasenha' => 'required|string|min:6',
            'terminos_aceptados' => 'required|accepted',
        ], [
            'terminos_aceptados.required' => 'Debes aceptar los términos y condiciones.',
            'terminos_aceptados.accepted' => 'Debes aceptar los términos y condiciones.',
        ]);

        $codigo = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        $now = now();
        $tokenHash = hash('sha256', 'registro:'.$request->correo);

        DB::table('auth_temporary_tokens')->where('expires_at', '<=', $now)->delete();
        DB::table('auth_temporary_tokens')->updateOrInsert(
            ['token_hash' => $tokenHash],
            [
                'purpose' => 'registro',
                'payload' => json_encode([
                    'codigo' => Hash::make($codigo),
                    'datos' => [
                        'Nombre' => $request->Nombre,
                        'correo' => $request->correo,
                        'telefono' => $request->telefono,
                        'contrasenha' => Hash::make($request->contrasenha),
                        'Roles_IDRol' => 3,
                        'terminos_aceptados' => $request->boolean('terminos_aceptados'),
                    ],
                ], JSON_THROW_ON_ERROR),
                'attempts' => 0,
                'expires_at' => $now->copy()->addMinutes(10),
                'created_at' => $now,
                'updated_at' => $now,
            ],
        );

        Mail::send('correos.codigo-verificacion', ['codigo' => $codigo], function ($mensaje) use ($request) {
            $mensaje->to($request->correo)->subject('Verifica tu cuenta - Book&Cut');
        });

        return response()->json(['result' => 'ok', 'message' => 'Codigo enviado']);
    }

    public function verifyRegisterCode(Request $request)
    {
        $request->validate(['correo' => 'required|email', 'codigo' => 'required|digits:6']);

        $tokenHash = hash('sha256', 'registro:'.$request->correo);
        $verification = DB::transaction(function () use ($request, $tokenHash): array {
            $record = DB::table('auth_temporary_tokens')
                ->where('token_hash', $tokenHash)
                ->where('purpose', 'registro')
                ->where('expires_at', '>', now())
                ->lockForUpdate()
                ->first();

            if (! $record) {
                return ['status' => 'expired'];
            }

            if ($record->attempts >= 5) {
                DB::table('auth_temporary_tokens')->where('token_hash', $tokenHash)->delete();

                return ['status' => 'locked'];
            }

            $registration = json_decode($record->payload, true, 512, JSON_THROW_ON_ERROR);

            if (! Hash::check($request->codigo, $registration['codigo'])) {
                DB::table('auth_temporary_tokens')
                    ->where('token_hash', $tokenHash)
                    ->update([
                        'attempts' => $record->attempts + 1,
                        'updated_at' => now(),
                    ]);

                return ['status' => 'invalid'];
            }

            if (! ($registration['datos']['terminos_aceptados'] ?? false)) {
                DB::table('auth_temporary_tokens')->where('token_hash', $tokenHash)->delete();

                return ['status' => 'terms_not_accepted'];
            }

            $user = usuario::create($registration['datos']);
            DB::table('auth_temporary_tokens')->where('token_hash', $tokenHash)->delete();

            return ['status' => 'verified', 'user' => $user];
        });

        if ($verification['status'] === 'expired') {
            return response()->json(['result' => 'error', 'message' => 'el codigo expiro, solicite uno nuevo'], 422);
        }

        if ($verification['status'] === 'locked') {
            return response()->json(['result' => 'error', 'message' => 'muchos intentos, solicita otro codigo'], 429);
        }

        if ($verification['status'] === 'invalid') {
            return response()->json(['result' => 'error', 'message' => 'el codigo es incorrecto'], 422);
        }

        if ($verification['status'] === 'terms_not_accepted') {
            return response()->json(['result' => 'error', 'message' => 'Debes aceptar los términos y condiciones'], 422);
        }

        $user = $verification['user'];

        return response()->json([
            'result' => 'ok',
            'message' => 'Usuario registrado exitosamente',
            'user' => $user,
            'token' => $user->createToken('book_cut_api')->plainTextToken,
        ], 201);
    }
}
