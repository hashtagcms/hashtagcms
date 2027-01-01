@extends(htcms_admin_config('theme') . '.index')

@section('content')

    <title-bar data-title="{!! htcms_get_module_name(request()->module_info) !!}" data-back-url="{{$backURL}}"></title-bar>

    @php

        $id = $results['id'] ?? 0;
        $category_id = old('category_id', $results['category_id'] ?? '');
        $category_prop_id = old('category_prop_id', $results['category_prop_id'] ?? '');
        $platform_id = old('platform_id', $results['platform_id'] ?? '');

        // A category with no name in the current language is listed by its link.
        $categoryOptions = [];
        foreach ($categories as $category) {
            $categoryOptions[] = ['id' => $category->id, 'name' => e($category->lang->name ?? $category->link_rewrite)];
        }

        // Two properties can have the same name with different values.
        $propertyOptions = [];
        foreach ($properties as $property) {
            $propertyOptions[] = ['id' => $property->id, 'name' => e($property->name.' = '.\Illuminate\Support\Str::limit($property->value, 60))];
        }

        // A saved mapping is shown as text. To change it, delete it and add another.
        $isEdit = $actionPerformed === 'edit';
        $details = $isEdit ? [
            'Category' => collect($categories)->firstWhere('id', $results['category_id'])?->lang->name ?? $results['category']['link_rewrite'] ?? '',
            'Property' => $results['property']['name'] ?? 'Deleted property',
            'Value' => $results['property']['value'] ?? '',
            'Description' => $results['property']['description'] ?? '',
            'Platform' => $results['platform']['name'] ?? '',
        ] : [];

    @endphp


    <div
        class="bg-white rounded-2xl shadow-xl shadow-slate-200/50 border border-slate-100 overflow-hidden max-w-3xl mx-auto">
        <!-- Card Header -->
        <div class="px-8 py-6 border-b border-gray-100 bg-gray-50/50">
            <h3 class="text-sm font-black uppercase tracking-[0.2em] text-slate-400">Category Property Mapping</h3>
        </div>

        @if($isEdit)
            <dl class="p-8 lg:p-10 space-y-6">
                @foreach($details as $label => $text)
                    <div class="space-y-1">
                        <dt class="text-sm font-medium text-slate-500">{{ $label }}</dt>
                        <dd class="text-base font-bold text-gray-900 break-words">{{ $text === '' ? '-' : $text }}</dd>
                    </div>
                @endforeach
            </dl>

            <div
                class="px-8 py-6 bg-slate-50 border-t border-slate-100 flex flex-col sm:flex-row items-center justify-end gap-4">
                <a href="{{$backURL}}"
                    class="w-full sm:w-auto text-center px-6 py-4 text-sm font-black uppercase tracking-widest text-slate-600 bg-white border border-slate-200 rounded-xl hover:bg-slate-50 transition-colors order-2 sm:order-1">Back</a>
                @if(isset($results['property']))
                    <a href="{{ htcms_admin_path('categoryproperty/edit/'.$results['property']['id']) }}"
                        class="w-full sm:w-auto px-12 py-4 bg-blue-600 hover:bg-blue-700 text-white text-sm font-black uppercase tracking-widest rounded-xl shadow-xl shadow-blue-600/20 transition-all active:scale-95 flex items-center justify-center gap-2 order-1 sm:order-2">
                        <i class="fa fa-pencil opacity-50"></i>
                        Edit Property
                    </a>
                @endif
            </div>
        @else
        <form action="{{htcms_get_save_path(request()->module_info->controller_name)}}" method="post"
            enctype="multipart/form-data" id="addEditForm">
            <div class="p-8 lg:p-10 space-y-8">
                {{csrf_field()}}
                {!! FormHelper::input('hidden', 'id', $id) !!}
                {!! FormHelper::input('hidden', 'backURL', $backURL) !!}
                {!! FormHelper::input('hidden', 'actionPerformed', $actionPerformed) !!}

                <div class="space-y-2">
                    {!! FormHelper::label('category_id', 'Category', array('class' => 'text-sm font-medium text-slate-700 block')) !!}
                    {!! FormHelper::select('category_id', $categoryOptions, array('id' => 'category_id', 'required' => 'required', 'class' => 'form-control w-full bg-white border transition-all duration-300 outline-none font-bold text-sm tracking-tight py-3.5 rounded-xl px-4 pl-3 hover:border-gray-300 border-gray-300 focus:border-blue-500 focus:ring-4 focus:ring-blue-500/10 text-gray-900'), $category_id) !!}
                    <p class="text-[10px] text-slate-400">A category of this site</p>
                </div>

                <div class="space-y-2">
                    {!! FormHelper::label('category_prop_id', 'Property', array('class' => 'text-sm font-medium text-slate-700 block')) !!}
                    {!! FormHelper::select('category_prop_id', $propertyOptions, array('id' => 'category_prop_id', 'required' => 'required', 'class' => 'form-control w-full bg-white border transition-all duration-300 outline-none font-bold text-sm tracking-tight py-3.5 rounded-xl px-4 pl-3 hover:border-gray-300 border-gray-300 focus:border-blue-500 focus:ring-4 focus:ring-blue-500/10 text-gray-900'), $category_prop_id) !!}
                    <p class="text-[10px] text-slate-400">To add one or change its value, go to Category Properties</p>
                </div>

                <div class="space-y-2">
                    {!! FormHelper::label('platform_id', 'Platform', array('class' => 'text-sm font-medium text-slate-700 block')) !!}
                    {!! FormHelper::select('platform_id', $platforms, array('id' => 'platform_id', 'required' => 'required', 'class' => 'form-control w-full bg-white border transition-all duration-300 outline-none font-bold text-sm tracking-tight py-3.5 rounded-xl px-4 pl-3 hover:border-gray-300 border-gray-300 focus:border-blue-500 focus:ring-4 focus:ring-blue-500/10 text-gray-900'), $platform_id) !!}
                    <p class="text-[10px] text-slate-400">The category has the property on this platform</p>
                </div>
            </div>

            <!-- Card Footer -->
            <div
                class="px-8 py-6 bg-slate-50 border-t border-slate-100 flex flex-col sm:flex-row items-center justify-end gap-4">
                <a href="{{$backURL ?? request()->headers->get('referer')}}"
                    class="w-full sm:w-auto text-center px-6 py-4 text-sm font-black uppercase tracking-widest text-slate-600 bg-white border border-slate-200 rounded-xl hover:bg-slate-50 transition-colors order-2 sm:order-1">Cancel</a>
                <button type="submit" name="submit"
                    class="w-full sm:w-auto px-12 py-4 bg-blue-600 hover:bg-blue-700 text-white text-sm font-black uppercase tracking-widest rounded-xl shadow-xl shadow-blue-600/20 transition-all active:scale-95 flex items-center justify-center gap-2 order-1 sm:order-2">
                    <i class="fa fa-save opacity-50"></i>
                    Save
                </button>
            </div>
        </form>
        @endif
    </div>

    @include(htcms_admin_get_view_path('common.validationerror-js'))

@endsection
