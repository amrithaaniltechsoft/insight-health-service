<?php

namespace App\Http\Controllers\AdminApi;

use App\Http\Controllers\Controller;
use App\Models\DigitalForm;
use App\Models\ServicePackage;
use Illuminate\Http\Request;

class FormBundleController extends Controller
{
    public function indexForms()
    {
        $forms = DigitalForm::orderByDesc('created_at')->get()->map(fn (DigitalForm $f) => [
            'id' => $f->id,
            'title' => $f->title,
            'category' => $f->category ?: 'General Intake',
            'description' => $f->description ?? '',
            'fields' => $f->fields ?? [],
            'status' => $f->status ?: 'active',
            'responses' => (int) $f->responses_count,
        ]);

        return response()->json([
            'status' => 'success',
            'data' => $forms,
        ]);
    }

    public function storeForm(Request $request)
    {
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'category' => 'nullable|string|max:100',
            'description' => 'nullable|string',
            'fields' => 'nullable|array',
            'status' => 'nullable|string|in:active,inactive',
        ]);

        $form = DigitalForm::create([
            'title' => $validated['title'],
            'category' => $validated['category'] ?? 'General Intake',
            'description' => $validated['description'] ?? '',
            'fields' => $validated['fields'] ?? [],
            'status' => $validated['status'] ?? 'active',
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Digital form created successfully',
            'data' => [
                'id' => $form->id,
                'title' => $form->title,
                'category' => $form->category ?: 'General Intake',
                'description' => $form->description ?? '',
                'fields' => $form->fields ?? [],
                'status' => $form->status ?: 'active',
                'responses' => (int) $form->responses_count,
            ],
        ], 201);
    }

    public function updateForm(Request $request, $id)
    {
        $form = DigitalForm::findOrFail($id);

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'category' => 'nullable|string|max:100',
            'description' => 'nullable|string',
            'fields' => 'nullable|array',
            'status' => 'nullable|string|in:active,inactive',
        ]);

        $form->update([
            'title' => $validated['title'],
            'category' => $validated['category'] ?? $form->category,
            'description' => $validated['description'] ?? '',
            'fields' => $validated['fields'] ?? $form->fields ?? [],
            'status' => $validated['status'] ?? $form->status ?? 'active',
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Digital form updated successfully',
            'data' => [
                'id' => $form->id,
                'title' => $form->title,
                'category' => $form->category ?: 'General Intake',
                'description' => $form->description ?? '',
                'fields' => $form->fields ?? [],
                'status' => $form->status ?: 'active',
                'responses' => (int) $form->responses_count,
            ],
        ]);
    }

    public function destroyForm($id)
    {
        $form = DigitalForm::findOrFail($id);
        $form->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'Digital form deleted successfully',
        ]);
    }

    public function indexPackages()
    {
        $packages = ServicePackage::orderByDesc('created_at')->get()->map(fn (ServicePackage $p) => [
            'id' => $p->id,
            'name' => $p->name,
            'description' => $p->description ?? '',
            'price' => (float) $p->price,
            'service_ids' => $p->service_ids ?? [],
            'services' => is_array($p->service_ids) ? count($p->service_ids) : 0,
            'status' => $p->status ?: 'active',
        ]);

        return response()->json([
            'status' => 'success',
            'data' => $packages,
        ]);
    }

    public function storePackage(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'price' => 'nullable|numeric|min:0',
            'service_ids' => 'nullable|array',
            'service_ids.*' => 'integer',
            'status' => 'nullable|string|in:active,inactive',
        ]);

        $serviceIds = array_values(array_unique(array_map('intval', $validated['service_ids'] ?? [])));

        $pkg = ServicePackage::create([
            'name' => $validated['name'],
            'description' => $validated['description'] ?? '',
            'price' => $validated['price'] ?? 0,
            'service_ids' => $serviceIds,
            'status' => $validated['status'] ?? 'active',
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Service package created successfully',
            'data' => [
                'id' => $pkg->id,
                'name' => $pkg->name,
                'description' => $pkg->description ?? '',
                'price' => (float) $pkg->price,
                'service_ids' => $pkg->service_ids ?? [],
                'services' => count($serviceIds),
                'status' => $pkg->status ?: 'active',
            ],
        ], 201);
    }

    public function updatePackage(Request $request, $id)
    {
        $pkg = ServicePackage::findOrFail($id);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'price' => 'nullable|numeric|min:0',
            'service_ids' => 'nullable|array',
            'service_ids.*' => 'integer',
            'status' => 'nullable|string|in:active,inactive',
        ]);

        $serviceIds = array_key_exists('service_ids', $validated)
            ? array_values(array_unique(array_map('intval', $validated['service_ids'] ?? [])))
            : ($pkg->service_ids ?? []);

        $pkg->update([
            'name' => $validated['name'],
            'description' => $validated['description'] ?? '',
            'price' => $validated['price'] ?? $pkg->price,
            'service_ids' => $serviceIds,
            'status' => $validated['status'] ?? $pkg->status ?? 'active',
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Service package updated successfully',
            'data' => [
                'id' => $pkg->id,
                'name' => $pkg->name,
                'description' => $pkg->description ?? '',
                'price' => (float) $pkg->price,
                'service_ids' => $pkg->service_ids ?? [],
                'services' => count($serviceIds),
                'status' => $pkg->status ?: 'active',
            ],
        ]);
    }

    public function destroyPackage($id)
    {
        $pkg = ServicePackage::findOrFail($id);
        $pkg->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'Service package deleted successfully',
        ]);
    }
}

