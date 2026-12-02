<?php

namespace App\Http\Controllers;

use App\Support\KaryawanDirectory;
use RuntimeException;

class KaryawanController extends Controller
{
    public function getKaryawan(KaryawanDirectory $directory)
    {
        try {
            $employees = $directory->activeEmployees();
        } catch (RuntimeException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
            ], 502);
        }

        return response()->json(['data' => $employees]);
    }
}
