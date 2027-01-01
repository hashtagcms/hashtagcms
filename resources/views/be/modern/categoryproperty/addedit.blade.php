@extends(htcms_admin_config('theme') . '.index')

@section('content')

    @php

        // After a failed save the page before this one is the form itself: keep where the form was opened from.
        $backURL = old('backURL', $backURL);
    @endphp

    <title-bar data-title="{!! htcms_get_module_name(request()->module_info) !!}" data-back-url="{{$backURL}}"></title-bar>

    @php

        $assignments = $results['assignments'] ?? [];

        $id = $results['id'] ?? 0;
        $name = old('name', $results['name'] ?? '');
        $value = old('value', $results['value'] ?? '');
        $description = old('description', $results['description'] ?? '');
        $lang_value = old('lang_value', $results['lang']['value'] ?? '');
        $lang_description = old('lang_description', $results['lang']['description'] ?? '');
        $convert_camelcase = old('convert_camelcase', $id > 0 ? 0 : 1);

        // After a failed save the posted selection wins, even an empty one.
        $isRetry = session()->hasOldInput('actionPerformed');
        $category_id = $isRetry ? (array) old('category_id', []) : array_unique(array_column($assignments, 'category_id'));
        $platform_id = $isRetry ? (array) old('platform_id', []) : array_unique(array_column($assignments, 'platform_id'));

        // A category with no name in the current language is listed by its link.
        $categoryOptions = [];
        foreach ($categories as $category) {
            $categoryOptions[] = [
                'id' => $category->id,
                'name' => e($category->lang->name ?? $category->link_rewrite),
                'parent_id' => $category->parent_id,
            ];
        }

    @endphp


    <div
        class="bg-white rounded-2xl shadow-xl shadow-slate-200/50 border border-slate-100 overflow-hidden max-w-3xl mx-auto">
        <!-- Card Header -->
        <div class="px-8 py-6 border-b border-gray-100 bg-gray-50/50">
            <h3 class="text-sm font-black uppercase tracking-[0.2em] text-slate-400">Category Property Definition</h3>
        </div>

        <form action="{{htcms_get_save_path(request()->module_info->controller_name)}}" method="post"
            enctype="multipart/form-data" id="addEditForm">
            <div class="p-8 lg:p-10 space-y-8">
                {{csrf_field()}}
                {!! FormHelper::input('hidden', 'id', $id) !!}
                {!! FormHelper::input('hidden', 'backURL', $backURL) !!}
                {!! FormHelper::input('hidden', 'actionPerformed', $actionPerformed) !!}

                <!-- Property Details -->
                <div class="space-y-6">
                    <div class="space-y-2">
                        {!! FormHelper::label('name', 'Property Name (Key)', array('class' => 'text-sm font-medium text-slate-700 block')) !!}
                        <div class="rounded-2xl border border-slate-100 bg-slate-50 overflow-hidden">
                            <div class="px-4 pt-4 pb-3">
                                {!! FormHelper::input('text', 'name', $name, array('class' => 'form-control w-full bg-white border transition-all duration-300 outline-none font-bold text-sm tracking-tight py-3.5 rounded-xl px-4 pl-3 hover:border-gray-300 border-gray-300 focus:border-blue-500 focus:ring-4 focus:ring-blue-500/10 text-gray-900', 'required' => 'required', 'maxlength' => 255, 'placeholder' => 'e.g. bannerColor or my_key')) !!}
                            </div>
                            <div class="px-4 py-3 border-t border-slate-100 flex items-center gap-3">
                                {!! FormHelper::input('hidden', 'convert_camelcase', '0', array('id' => 'convert_camelcase_off')) !!}
                                {!! FormHelper::checkbox('convert_camelcase', $convert_camelcase, array('id' => 'convert_camelcase', 'class' => 'w-4 h-4 rounded border-slate-300 text-blue-600 focus:ring-blue-500', 'value' => '1')) !!}
                                <div class="flex flex-col">
                                    {!! FormHelper::label('convert_camelcase', 'Always convert Key to camelCase', array('class' => 'text-sm font-semibold text-slate-700 cursor-pointer leading-tight')) !!}
                                    <span class="text-[10px] text-slate-400 font-medium">e.g. "my key" &rarr; "myKey"</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="space-y-2">
                        {!! FormHelper::label('value', 'Property Value', array('class' => 'text-sm font-medium text-slate-700 block')) !!}
                        {!! FormHelper::textarea('value', $value, array('rows' => 4, 'class' => 'form-control w-full bg-white border transition-all duration-300 outline-none font-bold text-sm tracking-tight py-3.5 rounded-xl px-4 pl-3 hover:border-gray-300 border-gray-300 focus:border-blue-500 focus:ring-4 focus:ring-blue-500/10 text-gray-900', 'maxlength' => 300)) !!}
                    </div>

                    <div class="space-y-2">
                        {!! FormHelper::label('description', 'Description', array('class' => 'text-sm font-medium text-slate-700 block')) !!}
                        {!! FormHelper::input('text', 'description', $description, array('class' => 'form-control w-full bg-white border transition-all duration-300 outline-none font-bold text-sm tracking-tight py-3.5 rounded-xl px-4 pl-3 hover:border-gray-300 border-gray-300 focus:border-blue-500 focus:ring-4 focus:ring-blue-500/10 text-gray-900', 'maxlength' => 255)) !!}
                    </div>

                    @if(count($otherSites) > 0)
                        <p class="text-xs text-amber-700 bg-amber-50 p-4 rounded-xl border border-amber-100">
                            All sites share this property. A new name, value or description also changes it on: {{ implode(', ', $otherSites) }}.
                        </p>
                    @endif

                    @if($translationLanguage !== null)
                        <div class="space-y-4 bg-blue-50/50 p-4 rounded-xl border border-blue-100">
                            <p class="text-sm font-bold text-blue-900">Translation: {{ $translationLanguage }} <span class="font-medium text-blue-600/80">(optional)</span></p>
                            <div class="space-y-2">
                                {!! FormHelper::label('lang_value', 'Value in this language', array('class' => 'text-sm font-medium text-slate-700 block')) !!}
                                {!! FormHelper::textarea('lang_value', $lang_value, array('rows' => 2, 'class' => 'form-control w-full bg-white border transition-all duration-300 outline-none font-bold text-sm tracking-tight py-3.5 rounded-xl px-4 pl-3 hover:border-gray-300 border-gray-300 focus:border-blue-500 focus:ring-4 focus:ring-blue-500/10 text-gray-900', 'maxlength' => 300)) !!}
                            </div>
                            <div class="space-y-2">
                                {!! FormHelper::label('lang_description', 'Description in this language', array('class' => 'text-sm font-medium text-slate-700 block')) !!}
                                {!! FormHelper::input('text', 'lang_description', $lang_description, array('class' => 'form-control w-full bg-white border transition-all duration-300 outline-none font-bold text-sm tracking-tight py-3.5 rounded-xl px-4 pl-3 hover:border-gray-300 border-gray-300 focus:border-blue-500 focus:ring-4 focus:ring-blue-500/10 text-gray-900', 'maxlength' => 255)) !!}
                            </div>
                            <p class="text-[10px] text-blue-600/80">Leave blank to use the value and description above. Switch the admin's language to translate to another one.</p>
                        </div>
                    @endif
                </div>

                <!-- Category & Platform Assignment -->
                <div class="p-6 bg-slate-50/50 rounded-2xl border border-slate-100 space-y-6">
                    <h4 class="text-[10px] font-black uppercase tracking-widest text-slate-400">Contextual Assignment</h4>

                    <div class="space-y-2">
                        {!! FormHelper::label('category_id', 'Assigned Categories', array('class' => 'text-sm font-medium text-slate-700 block')) !!}
                        <div class="mt-1">
                            {!! FormHelper::select('category_id[]', $categoryOptions, array('id' => 'category_id', 'class' => 'form-control w-full bg-white border transition-all duration-300 outline-none font-bold text-sm tracking-tight py-3.5 rounded-xl px-4 pl-3 hover:border-gray-300 border-gray-300 focus:border-blue-500 focus:ring-4 focus:ring-blue-500/10 text-gray-900', 'size' => 10), $category_id) !!}
                        </div>
                        <p class="text-[10px] text-slate-400">Select one or more categories of this site</p>
                    </div>
                    <div class="space-y-2">
                        {!! FormHelper::label('platform_id', 'Assigned Platforms', array('class' => 'text-sm font-medium text-slate-700 block')) !!}
                        <div class="mt-1">
                            {!! FormHelper::select('platform_id[]', $platforms, array('id' => 'platform_id', 'class' => 'form-control w-full bg-white border transition-all duration-300 outline-none font-bold text-sm tracking-tight py-3.5 rounded-xl px-4 pl-3 hover:border-gray-300 border-gray-300 focus:border-blue-500 focus:ring-4 focus:ring-blue-500/10 text-gray-900', 'size' => 5), $platform_id) !!}
                        </div>
                        <p class="text-[10px] text-slate-400">The selected categories get the property on each of these platforms</p>
                    </div>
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
    </div>

    @include(htcms_admin_get_view_path('common.validationerror-js'))

@endsection
