<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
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
            'categories' => $this->categories->list($request->query('q')),
            'summary' => $this->categories->summary(),
        ]);
    }

    public function store(): RedirectResponse
    {
        return $this->pending('inventory.categories.index');
    }
}
