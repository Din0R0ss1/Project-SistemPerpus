<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Book;

class BookController extends Controller
{
    public function index()
{
    return response()->json(Book::all());
}
public function reduceStock($id)
{
    $book = Book::findOrFail($id);

    if ($book->stok <= 0) {
        return response()->json([
            'message' => 'Stok habis'
        ], 400);
    }

    $book->stok -= 1;
    $book->save();

    return response()->json(['message' => 'stok dikurangi']);
}

public function addStock($id)
{
    $book = Book::findOrFail($id);
    $book->stok += 1;
    $book->save();

    return response()->json(['message' => 'stok ditambah']);
}

public function store(Request $request)
{

$request->validate([
    'judul' => 'required|string|max:255',
    'penulis' => 'required|string|max:255',
    'stok' => 'required|integer|min:0',
    'status' => 'nullable|string',
    'image' => 'nullable|string'
]);
    $book = Book::create($request->all());

    return response()->json($book, 201);
}

public function update(Request $request, $id)
{
    $request->validate([
        'judul' => 'required|string|max:255',
        'penulis' => 'required|string|max:255',
        'stok' => 'required|integer|min:0'
    ]);

    $book = Book::findOrFail($id);

   $book->update($request->only([
    'judul', 
    'penulis', 
    'stok', 
    'status', 
    'image'
]));

    return response()->json([
        'message' => 'Buku berhasil diupdate',
        'data' => $book
    ]);
}

public function destroy($id)
{
    $book = Book::findOrFail($id);
    $book->delete();

    return response()->json(['message' => 'Buku berhasil dihapus']);
}
}
