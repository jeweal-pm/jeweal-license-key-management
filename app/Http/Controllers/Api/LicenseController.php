<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\LicenseException;
use App\Http\Controllers\Controller;
use App\Services\LicenseService;
use App\Services\LicenseTokenSigner;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LicenseController extends Controller
{
    public function __construct(private readonly LicenseService $licenses, private readonly LicenseTokenSigner $signer) {}

    public function lookup(Request $request): JsonResponse
    {
        if ($response = $this->contractResponse($request)) {
            return $response;
        }
        $input = $request->validate(['email' => ['required', 'email', 'max:190']]);
        try {
            return response()->json($this->licenses->lookup($request->attributes->get('license_instance')->id, $input['email']));
        } catch (LicenseException $error) {
            return $this->error($request, $error);
        }
    }

    public function activate(Request $request): JsonResponse
    {
        if ($response = $this->contractResponse($request)) {
            return $response;
        }
        $input = $request->validate(['email' => ['required', 'email', 'max:190'], 'key' => ['required', 'string', 'max:64']]);
        try {
            $token = $this->licenses->activate($request->attributes->get('license_instance')->id, $input['email'], $input['key']);
            return response()->json(['token' => $token]);
        } catch (LicenseException $error) {
            return $this->error($request, $error);
        }
    }

    public function refresh(Request $request): JsonResponse
    {
        if ($response = $this->contractResponse($request)) {
            return $response;
        }
        $input = $request->validate(['email' => ['required', 'email', 'max:190']]);
        try {
            return response()->json(['token' => $this->licenses->refresh($request->attributes->get('license_instance')->id, $input['email'])]);
        } catch (LicenseException $error) {
            return $this->error($request, $error);
        }
    }

    public function publicKeys(): JsonResponse
    {
        try {
            $kid = (string) config('license.signing_kid');
            $key = $this->signer->publicKey();

            return response()->json(['keys' => [[
                'kid' => $kid,
                'kty' => 'OKP',
                'crv' => 'Ed25519',
                'alg' => 'EdDSA',
                'use' => 'sig',
                'x' => rtrim(strtr(base64_encode($key), '+/', '-_'), '='),
            ]]]);
        } catch (\Throwable) {
            return response()->json(['error' => ['code' => 'SIGNING_UNAVAILABLE', 'message' => 'License signing is unavailable.']], 503);
        }
    }

    private function contractResponse(Request $request): ?JsonResponse
    {
        $contractVersion = $request->header('X-License-Contract-Version');
        if ($contractVersion !== null && $contractVersion !== '2') {
            return response()->json([
                'error' => ['code' => 'UNSUPPORTED_CONTRACT_VERSION', 'message' => 'Set X-License-Contract-Version: 2.'],
                'requestId' => $request->attributes->get('request_id'),
            ], 400);
        }

        return null;
    }

    private function error(Request $request, LicenseException $error): JsonResponse
    {
        return response()->json([
            'error' => ['code' => $error->errorCode, 'message' => $error->getMessage()],
            'requestId' => $request->attributes->get('request_id'),
        ], $error->httpStatus);
    }
}
