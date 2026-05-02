<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use App\Models\Loan;

class LoanController extends Controller
{
    // 🔹 GET ALL
public function index()
{
    $loans = Loan::all();

    $result = $loans->map(function ($loan) {

        $user = null;
        $book = null;

        try {
            $userRes = Http::timeout(2)->get("http://127.0.0.1:8001/api/users/" . $loan->user_id);
            if ($userRes->ok()) $user = $userRes->json();
        } catch (\Exception $e) {}

        try {
            $bookRes = Http::timeout(2)->get("http://127.0.0.1:8002/api/books/" . $loan->book_id);
            if ($bookRes->ok()) $book = $bookRes->json();
        } catch (\Exception $e) {}

        return [
            'id' => $loan->id,
            'user_name' => $user['name'] ?? 'Unknown',
            'book_title' => $book['judul'] ?? 'Unknown',
            'loan_date' => $loan->loan_date,
            'return_date' => $loan->return_date,
            'status' => $loan->status
        ];
    });

    return response()->json($result);
}
    // 🔹 GET BY ID
    public function show($id)
    {
        $loan = Loan::find($id);

        if (!$loan) {
            return response()->json(['message' => 'Peminjaman tidak ditemukan'], 404);
        }

        return response()->json($loan);
    }

    // 🔹 CREATE LOAN
    public function store(Request $request)
    {
        $request->validate([
            'user_id' => 'required|integer',
            'book_id' => 'required|integer'
        ]);

        $userId = $request->user_id;
        $bookId = $request->book_id;

        // ✅ CEK USER
        $userResponse = Http::get("http://127.0.0.1:8001/api/users/$userId");

        if ($userResponse->failed()) {
            return response()->json([
                'message' => 'User tidak ditemukan'
            ], 404);
        }

        // ✅ CEK BOOK
        $bookResponse = Http::get("http://127.0.0.1:8002/api/books/$bookId");

        if ($bookResponse->failed()) {
            return response()->json([
                'message' => 'Buku tidak ditemukan'
            ], 404);
        }

        $book = $bookResponse->json();

        // ✅ VALIDASI FORMAT
        if (!isset($book['stok'])) {
            return response()->json([
                'message' => 'Format data buku salah',
                'debug' => $book
            ], 500);
        }

        // ✅ VALIDASI STOK
        if ($book['stok'] <= 0) {
            return response()->json([
                'message' => 'Stok tidak tersedia'
            ], 400);
        }

        // ✅ REDUCE STOCK
        $reduce = Http::put("http://127.0.0.1:8002/api/books/$bookId/reduce-stock");

        if ($reduce->failed()) {
            return response()->json([
                'message' => 'Gagal mengurangi stok buku'
            ], 500);
        }

        // ✅ SIMPAN LOAN
        try {
            $loan = Loan::create([
                'user_id' => $userId,
                'book_id' => $bookId,
                'loan_date' => now(),
                'return_date' => null,
                'status' => 'active' // 🔥 SESUAI FRONTEND
            ]);
        } catch (\Exception $e) {
            // rollback stok kalau gagal simpan
            Http::put("http://127.0.0.1:8002/api/books/$bookId/add-stock");

            return response()->json([
                'message' => 'Gagal menyimpan data loan'
            ], 500);
        }

        return response()->json([
            'message' => 'Peminjaman berhasil',
            'data' => $loan
        ], 201);
    }

    // 🔹 RETURN BOOK
    public function returnBook($id)
    {
        $loan = Loan::find($id);

        if (!$loan) {
            return response()->json(['message' => 'Loan tidak ditemukan'], 404);
        }

        if ($loan->status === 'returned') {
            return response()->json([
                'message' => 'Buku sudah dikembalikan'
            ], 400);
        }

        $loan->update([
            'return_date' => now(),
            'status' => 'returned'
        ]);

        // tambah stok kembali
        Http::put("http://127.0.0.1:8002/api/books/$loan->book_id/add-stock");

        return response()->json([
            'message' => 'Buku berhasil dikembalikan',
            'data' => $loan
        ]);
    }

    // 🔹 UPDATE LOAN
    public function update(Request $request, $id)
    {
        $request->validate([
            'user_id' => 'required|integer',
            'book_id' => 'required|integer',
            'loan_date' => 'required|date',
            'return_date' => 'nullable|date',
            'status' => 'required|string'
        ]);

        $loan = Loan::findOrFail($id);

        $loan->update([
            'user_id' => $request->user_id,
            'book_id' => $request->book_id,
            'loan_date' => $request->loan_date,
            'return_date' => $request->return_date,
            'status' => $request->status
        ]);

        return response()->json([
            'message' => 'Peminjaman berhasil diupdate',
            'data' => $loan
        ]);
    }

    // 🔹 DELETE LOAN
    public function destroy($id)
    {
        $loan = Loan::findOrFail($id);

        // kalau belum dikembalikan → balikin stok
        if ($loan->status !== 'returned') {
            Http::put("http://127.0.0.1:8002/api/books/$loan->book_id/add-stock");
        }

        $loan->delete();

        return response()->json([
            'message' => 'Peminjaman berhasil dihapus'
        ]);
    }
}