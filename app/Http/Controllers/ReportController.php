<?php

namespace App\Http\Controllers;

use App\Http\Requests\SalesReportRequest;
use App\Services\ReportService;
use Illuminate\Http\JsonResponse;

class ReportController extends Controller
{
    public function __construct(private readonly ReportService $reports) {}

    /** Informe de ventas del vendedor autenticado */
    public function sales(SalesReportRequest $request): JsonResponse
    {
        return response()->json($this->reports->salesForSeller(
            $request->user()->id,
            $request->validated('from'),
            $request->validated('to'),
        ));
    }
}
