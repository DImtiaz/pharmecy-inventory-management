<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Manufacturer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Manufacturers and categories: simple name-only lookup tables.
 */
class LookupController extends Controller
{
    /** @return class-string<Model> */
    private function model(string $type): string
    {
        return match ($type) {
            'manufacturers' => Manufacturer::class,
            'categories' => Category::class,
            default => abort(404),
        };
    }

    public function index(Request $request, string $type): Response
    {
        $model = $this->model($type);
        $q = trim((string) $request->query('q'));

        return Inertia::render('lookups/index', [
            'type' => $type,
            'items' => $model::query()->withCount('medicines')
                ->when($q !== '', fn ($query) => $query->where('name', 'like', "%{$q}%"))
                ->orderBy('name')->paginate(30)->withQueryString()
                ->through(fn ($i) => ['id' => $i->id, 'name' => $i->name, 'medicines_count' => $i->medicines_count]),
            'filters' => ['q' => $q],
        ]);
    }

    public function store(Request $request, string $type): RedirectResponse
    {
        $model = $this->model($type);
        $data = $request->validate(['name' => ['required', 'string', 'max:255', Rule::unique((new $model)->getTable(), 'name')]]);
        $model::query()->create($data);
        $this->toast(__('Saved.'));

        return back();
    }

    public function update(Request $request, string $type, int $id): RedirectResponse
    {
        $model = $this->model($type);
        $item = $model::query()->findOrFail($id);
        $data = $request->validate(['name' => ['required', 'string', 'max:255', Rule::unique($item->getTable(), 'name')->ignore($id)]]);
        $item->update($data);
        $this->toast(__('Saved.'));

        return back();
    }

    public function destroy(string $type, int $id): RedirectResponse
    {
        $item = $this->model($type)::query()->withCount('medicines')->findOrFail($id);

        if ($item->medicines_count > 0) {
            $this->toast(__('In use by :n medicine(s); cannot delete.', ['n' => $item->medicines_count]), 'error');

            return back();
        }

        $item->delete();
        $this->toast(__('Deleted.'));

        return back();
    }
}
