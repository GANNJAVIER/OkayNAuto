<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Support\Pages;
use App\Services\Inventory\CategoryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CategoryController extends Controller
{
    public function __construct(private CategoryService $categories) {}

    public function index(Request $request): View
    {
        return view('inventory.categories.index', [
            'categories' => Pages::of($this->categories->list($request->query('q'))),
            'summary' => $this->categories->summary(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $names = array_map('mb_strtolower', $this->categories->names());

        $data = $request->validate([
            'name' => ['bail', 'required', 'string', 'max:60', function ($attribute, $value, $fail) use ($names) {
                if (in_array(mb_strtolower(trim($value)), $names, true)) {
                    $fail('This category already exists.');
                }
            }],
        ], [], ['name' => 'category name']);

        $name = trim($data['name']);
        $this->categories->create($name);

        return redirect()->route('inventory.categories.index')
            ->with('success', "Category {$name} added.");
    }
}
