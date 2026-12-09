@extends('layouts.admin')

@section('title', 'Categories')
@section('page_title', 'Categories')

@section('content')
<div class="space-y-6">
    <!-- Page Header -->
    <div>
        <h2 class="text-2xl font-extrabold text-slate-900 tracking-tight">Categories</h2>
        <p class="text-xs text-slate-500 mt-0.5">Organize your dairy products into clear storefront categories.</p>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <!-- Add Category Form -->
        <div class="lg:col-span-1">
            <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs p-5 sticky top-24">
                <h3 class="text-sm font-bold text-slate-900">Add Category</h3>
                <p class="text-xs text-slate-500 mt-0.5 mb-5">Create a new category for your products.</p>

                <form action="{{ route('admin.categories.store') }}" method="POST" class="space-y-4">
                    @csrf
                    <div>
                        <label for="category_name" class="block text-xs font-semibold text-slate-700 mb-1.5">Category Name</label>
                        <input type="text" name="category_name" id="category_name" required value="{{ old('category_name') }}"
                            class="block w-full px-3 py-2.5 bg-slate-50 focus:bg-white border border-slate-200 rounded-xl text-slate-900 focus:outline-none focus:ring-2 focus:ring-sky-500/20 focus:border-sky-500 text-xs transition placeholder:text-slate-400"
                            placeholder="e.g. Fresh Milk, Yogurt">
                        @error('category_name')
                            <p class="mt-1 text-xs text-rose-600 font-semibold">{{ $message }}</p>
                        @enderror
                    </div>

                    <button type="submit" class="w-full inline-flex items-center justify-center gap-1.5 py-2.5 px-4 rounded-xl text-xs font-bold text-white bg-sky-600 hover:bg-sky-700 transition cursor-pointer">
                        <i class="bi bi-plus-lg"></i>
                        <span>Add Category</span>
                    </button>
                </form>
            </div>
        </div>

        <!-- Category List -->
        <div class="lg:col-span-2">
            <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
                <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between">
                    <h3 class="text-sm font-bold text-slate-900">All Categories</h3>
                    <span class="px-2.5 py-1 rounded-full text-xs font-bold bg-slate-100 text-slate-700">
                        {{ $categories->count() }} {{ \Illuminate\Support\Str::plural('category', $categories->count()) }}
                    </span>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse text-xs">
                        <thead class="bg-slate-50/80 border-b border-slate-100 text-slate-500">
                            <tr>
                                <th class="py-3.5 px-5 font-bold">Category Name</th>
                                <th class="py-3.5 px-5 font-bold text-center">Products</th>
                                <th class="py-3.5 px-5 font-bold">Created</th>
                                <th class="py-3.5 px-5 font-bold text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 bg-white">
                            @forelse($categories as $category)
                                <tr class="hover:bg-slate-50/70 transition-colors">
                                    <td class="py-4 px-5 text-sm font-bold text-slate-900">{{ $category->category_name }}</td>
                                    <td class="py-4 px-5 text-center">
                                        <span class="inline-flex items-center px-2.5 py-1 rounded-full text-[11px] font-bold {{ $category->products_count > 0 ? 'bg-sky-50 text-sky-700 border border-sky-200/80' : 'bg-slate-100 text-slate-500' }}">
                                            {{ $category->products_count }} {{ \Illuminate\Support\Str::plural('product', $category->products_count) }}
                                        </span>
                                    </td>
                                    <td class="py-4 px-5 text-slate-500">{{ $category->created_at->format('M d, Y') }}</td>
                                    <td class="py-4 px-5 text-right">
                                        @if($category->products_count == 0)
                                            <form action="{{ route('admin.categories.destroy', $category->id) }}" method="POST"
                                                  onsubmit="return confirm('Delete category {{ addslashes($category->category_name) }}?');" class="inline">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg text-xs font-semibold text-rose-700 bg-rose-50 hover:bg-rose-100 border border-rose-200/80 transition cursor-pointer">
                                                    <i class="bi bi-trash3 text-[11px]"></i>
                                                    <span>Delete</span>
                                                </button>
                                            </form>
                                        @else
                                            <span class="text-xs text-slate-400">In use</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="py-12 text-center">
                                        <p class="text-sm font-bold text-slate-800">No categories yet</p>
                                        <p class="text-xs text-slate-500 mt-1">Create your first category using the form on the left.</p>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
