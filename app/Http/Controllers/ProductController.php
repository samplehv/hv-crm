<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Support\Audit;
use App\Support\Importer;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Price list. Everyone can look it up; only catalogue.edit changes it; cost needs quotes.margin. */
class ProductController extends Controller
{
    public function index(Request $request)
    {
        $f = $request->validate(['section' => ['nullable', Rule::in(config('crm.quote_sections'))], 'all' => ['nullable', 'boolean']]);
        $q = Product::query()->orderBy('section')->orderBy('name');
        if (! empty($f['section'])) {
            $q->where('section', $f['section']);
        }
        if (! $request->boolean('all')) {
            $q->where('active', true);
        }

        return view('products.index', [
            'products' => $q->paginate(100)->withQueryString(), 'f' => $f,
            'canEdit' => $request->user()->can('create', Product::class),
            'canSeeCost' => $request->user()->hasPerm('quotes.margin'),
        ]);
    }

    public function create(Request $request)
    {
        $this->authorize('create', Product::class);

        return view('products.form', ['p' => new Product(['unit' => 'Nos', 'gst_pct' => 18, 'section' => 'General', 'active' => true]), 'canSeeCost' => $request->user()->hasPerm('quotes.margin')]);
    }

    public function store(Request $request)
    {
        $this->authorize('create', Product::class);
        $p = new Product;
        $this->fill($request, $p);
        $p->save();
        Audit::log('product.created', $p);

        return redirect()->route('products.index')->with('status', 'Added to the price list.');
    }

    public function edit(Request $request, Product $product)
    {
        $this->authorize('update', $product);

        return view('products.form', ['p' => $product, 'canSeeCost' => $request->user()->hasPerm('quotes.margin')]);
    }

    public function update(Request $request, Product $product)
    {
        $this->authorize('update', $product);
        $this->fill($request, $product);
        $product->save();
        Audit::log('product.updated', $product, ['fields' => array_keys($product->getChanges())]);

        return redirect()->route('products.index')->with('status', 'Saved.');
    }

    private function fill(Request $request, Product $p): void
    {
        $data = $request->validate([
            'code' => ['nullable', 'string', 'max:40', Rule::unique('products', 'code')->ignore($p->id)],
            'name' => ['required', 'string', 'max:300'],
            'make' => ['nullable', 'string', 'max:80'],
            'section' => ['required', Rule::in(config('crm.quote_sections'))],
            'unit' => ['required', Rule::in(config('crm.units'))],
            'hsn' => ['nullable', 'regex:/^\d{4,8}$/'],
            'gst_pct' => ['required', Rule::in(array_map('strval', config('crm.gst_rates')))],
            'rate' => ['required', 'string', 'max:20'],
            'cost' => ['nullable', 'string', 'max:20'],
            'active' => ['nullable', 'boolean'],
        ], ['hsn.regex' => 'HSN or SAC is 4 to 8 digits.']);
        $rate = Importer::money($data['rate']);
        if ($rate === null) {
            throw ValidationException::withMessages(['rate' => 'Enter the rate in rupees, e.g. 85000 or 1.2 L.']);
        }
        $p->fill(collect($data)->only(['code', 'name', 'make', 'section', 'unit', 'hsn', 'gst_pct'])->all());
        $p->rate = $rate;
        $p->active = $request->boolean('active');
        if ($request->user()->hasPerm('quotes.margin') && filled($data['cost'] ?? null)) {
            $cost = Importer::money($data['cost']);
            if ($cost === null) {
                throw ValidationException::withMessages(['cost' => 'Enter the cost in rupees.']);
            }
            $p->cost = $cost;
        }
    }
}
