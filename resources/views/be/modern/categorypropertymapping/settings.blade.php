@extends(htcms_admin_config('theme') . '.index')

@section('content')

    <title-bar data-title="{!! htcms_get_module_name(request()->module_info) !!}" data-back-url="{{$backURL}}"
        data-show-copy="false" data-show-paste="false"></title-bar>

    @if($category === null)
        <p class="bg-white rounded-lg shadow-lg border border-gray-100 p-8 text-sm text-slate-600">This site has no categories yet.</p>
    @else
        @php
            $path = 'categorypropertymapping/settings/';
            $tabs = $platforms->map(fn ($item) => ['id' => (string) $item->id, 'label' => $item->name, 'href' => htcms_admin_path($path.$category->id.'/'.$item->id)]);
        @endphp
        <div class="space-y-6">
            <div class="max-w-md space-y-2">
                <label for="mapping_category" class="text-sm font-medium text-slate-700 block">Category</label>
                <select id="mapping_category" class="form-control w-full bg-white border transition-all duration-300 outline-none font-bold text-sm tracking-tight py-3.5 rounded-xl px-4 pl-3 hover:border-gray-300 border-gray-300 focus:border-blue-500 focus:ring-4 focus:ring-blue-500/10 text-gray-900">
                    @foreach($categories as $item)
                        {{-- A category with no name in the current language is listed by its link. --}}
                        <option value="{{ htcms_admin_path($path.$item->id.'/'.$platform->id) }}" @selected($item->id === $category->id) v-pre>{{ $item->lang->name ?? $item->link_rewrite }}</option>
                    @endforeach
                </select>
            </div>

            <div class="overflow-auto">
                <tab-view data-tabs="{{ json_encode($tabs) }}" data-active-tab="{{ $platform->id }}"></tab-view>
            </div>

            <site-wise
                data-site-data="{{ json_encode($attached) }}"
                data-all-data="{{ json_encode($allData) }}"
                data-current-key="{{ $category->id }}-{{ $platform->id }}"
                data-site-id="{{ htcms_get_siteId_for_admin() }}"
                data-controller-name="categorypropertymapping"
            ></site-wise>
        </div>
    @endif

@endsection

@push('scripts')
    <script>
        // On the document, because the admin's Vue app replaces the select when it starts.
        document.addEventListener('change', function (event) {
            if (event.target.id === 'mapping_category') {
                window.location.href = event.target.value;
            }
        });
    </script>
@endpush
