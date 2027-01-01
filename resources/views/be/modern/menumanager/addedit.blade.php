@extends(htcms_admin_config('theme') . '.index')

@section('content')

    @php
        // After a failed save the page before this one is the form itself: keep where the form was opened from.
        $backURL = old('backURL', $backURL);
    @endphp

    <title-bar data-title="{!! htcms_get_module_name(request()->module_info) !!}" data-back-url="{{$backURL}}"
        data-show-copy="false" data-show-paste="false"></title-bar>

    @php
        $id = $results['id'] ?? 0;
        $name = old('name', $results['lang']['name'] ?? '');
        $menu_group = old('menu_group', $results['menu_group'] ?? 'header');
        $parent_id = old('parent_id', $results['parent_id'] ?? '');
        $link_rewrite = old('link_rewrite', $results['link_rewrite'] ?? '');
        $page = old('page', $results['page'] ?? '');
        $platform_id = old('platform_id', $results['platform_id'] ?? '');
        $mobile_action = old('mobile_action', $results['mobile_action'] ?? '');
        $icons_css = old('icons_css', $results['icons_css'] ?? '');
        $icon = $results['icon'] ?? '';
        $link_tag_image = $results['link_tag_image'] ?? '';
        $menu_type = old('menu_type', $results['menu_type'] ?? 'link');
        $menu_category = old('menu_category', $results['menu_category'] ?? '');
        $module_alias = old('module_alias', $results['module_alias'] ?? '');
        $module_tag = old('module_tag', $results['module_tag'] ?? '');
        $target_version = old('target_version', $results['target_version'] ?? '');
        $login_required = session()->hasOldInput('actionPerformed') ? old('login_required', 0) : ($results['login_required'] ?? 0);
        // After a failed save an unticked box is not in the old input.
        $publish_status = session()->hasOldInput('actionPerformed') ? old('publish_status', 0) : ($results['publish_status'] ?? 1);

        $labelCss = 'text-sm font-medium text-slate-700 block';
        $inputCss = 'form-control w-full bg-white border transition-all duration-300 outline-none font-bold text-sm tracking-tight py-3.5 rounded-xl px-4 pl-3 hover:border-gray-300 border-gray-300 focus:border-blue-500 focus:ring-4 focus:ring-blue-500/10 text-gray-900';
        $hintCss = 'text-xs text-slate-500';
        // An item cannot be inside itself. The names are typed by staff: FormHelper prints them as they are.
        $sectionOptions = [];
        foreach ($sections as $section) {
            if ($section['id'] != $id) {
                $sectionOptions[] = ['id' => $section['id'], 'name' => e($section['name'])];
            }
        }
    @endphp

    <div
        class="bg-white rounded-2xl shadow-xl shadow-slate-200/50 border border-slate-100 overflow-hidden max-w-2xl mx-auto">
        <div class="px-8 py-6 border-b border-gray-100 bg-gray-50/50">
            <h3 class="text-xs font-black uppercase tracking-[0.2em] text-slate-400">Menu Item</h3>
        </div>

        <form action="{{htcms_get_save_path(request()->module_info->controller_name)}}" method="post" enctype="multipart/form-data" id="addEditForm">
            <div class="p-8 lg:p-10 space-y-6">
                {{csrf_field()}}
                {!! FormHelper::input('hidden', 'id', $id) !!}
                {!! FormHelper::input('hidden', 'backURL', $backURL) !!}
                {!! FormHelper::input('hidden', 'actionPerformed', $actionPerformed) !!}

                <div class="space-y-2">
                    {!! FormHelper::label('page', 'Page', array('class' => $labelCss)) !!}
                    {!! FormHelper::input('text', 'page', $page, array('class' => $inputCss, 'maxlength' => 255)) !!}
                    <p class="{{$hintCss}}">The page this item is for. Leave it empty for every page.</p>
                </div>

                <div class="space-y-2">
                    {!! FormHelper::label('existing_group', 'Choose Existing Group', array('class' => $labelCss)) !!}
                    <select id="existing_group" class="{{$inputCss}}" onchange="if (this.value) { document.getElementById('menu_group').value = this.value; }">
                        <option value="">Select</option>
                        @foreach($groups as $group)
                            <option value="{{$group}}" @if($group === $menu_group) selected @endif>{{$group}}</option>
                        @endforeach
                    </select>
                </div>

                <div class="space-y-2">
                    {!! FormHelper::label('menu_group', 'Menu Group', array('class' => $labelCss)) !!}
                    {!! FormHelper::input('text', 'menu_group', $menu_group, array('class' => $inputCss, 'maxlength' => 60)) !!}
                    <p class="{{$hintCss}}">Choose one above, or type a new name to start a menu. An item inside a section is always in the section's menu.</p>
                </div>

                <div class="space-y-2">
                    {!! FormHelper::label('parent_id', 'Parent', array('class' => $labelCss)) !!}
                    {!! FormHelper::select('parent_id', $sectionOptions, array('class' => $inputCss), $parent_id, null, 'None: top level') !!}
                    <p class="{{$hintCss}}">A top-level item with other items inside it becomes a dropdown or a heading.</p>
                </div>

                <div class="space-y-2">
                    {!! FormHelper::label('name', 'Name', array('class' => $labelCss)) !!}
                    {!! FormHelper::input('text', 'name', $name, array('class' => $inputCss, 'required' => 'required', 'maxlength' => 255)) !!}
                </div>

                <div class="space-y-2">
                    {!! FormHelper::label('platform_id', 'Choose Platform', array('class' => $labelCss)) !!}
                    {!! FormHelper::select('platform_id', $platforms, array('class' => $inputCss), $platform_id, null, 'Every platform') !!}
                    <p class="{{$hintCss}}">Pick one to show the item on that platform only.</p>
                </div>

                <div class="space-y-2">
                    {!! FormHelper::label('link_rewrite', 'Link Rewrite', array('class' => $labelCss)) !!}
                    {!! FormHelper::input('text', 'link_rewrite', $link_rewrite, array('class' => $inputCss, 'maxlength' => 255, 'placeholder' => '/blog')) !!}
                    <p class="{{$hintCss}}">Start with / for a page of this site, or https:// for another site. Leave it empty for a dropdown or a heading.</p>
                </div>

                <div class="space-y-2">
                    {!! FormHelper::label('mobile_action', 'Mobile Action', array('class' => $labelCss)) !!}
                    {!! FormHelper::textarea('mobile_action', $mobile_action, array('class' => $inputCss, 'rows' => 4)) !!}
                    <p class="{{$hintCss}}">What a mobile app does when the item is tapped. The website does not use it.</p>
                </div>

                <div class="space-y-2">
                    {!! FormHelper::label('icons_css', 'Icon CSS/Appearance', array('class' => $labelCss)) !!}
                    {!! FormHelper::input('text', 'icons_css', $icons_css, array('class' => $inputCss, 'maxlength' => 5000, 'placeholder' => 'fa fa-home')) !!}
                    <p class="{{$hintCss}}">CSS classes such as fa fa-home show as an icon on the website.</p>
                </div>

                <div class="space-y-2">
                    {!! FormHelper::label('icon', 'Icon', array('class' => $labelCss)) !!}
                    {!! FormHelper::file('icon', $icon, array('accept' => '.jpg,.jpeg,.png', 'class' => 'text-xs'), true, 60) !!}
                    <p class="{{$hintCss}}">Upload app compatible jpg/png images only. An icon image is shown instead of the icon CSS.</p>
                </div>

                <div class="space-y-2">
                    {!! FormHelper::label('link_tag_image', 'Link Tag Image', array('class' => $labelCss)) !!}
                    {!! FormHelper::file('link_tag_image', $link_tag_image, array('accept' => '.jpg,.jpeg,.png', 'class' => 'text-xs'), true, 60) !!}
                    <p class="{{$hintCss}}">A small jpg/png image after the name, such as a "New" tag.</p>
                </div>

                <div class="space-y-2">
                    {!! FormHelper::label('menu_type', 'Menu Type', array('class' => $labelCss)) !!}
                    {!! FormHelper::select('menu_type', $menuTypes, array('class' => $inputCss), $menu_type, 'plain_array', '') !!}
                    <p class="{{$hintCss}}">Module shows a frontend module inside the item.</p>
                </div>

                <div class="space-y-2">
                    {!! FormHelper::label('module_alias', 'Module Alias', array('class' => $labelCss)) !!}
                    <hc-auto-suggest id="module_alias" name="module_alias" value="{{ $module_alias }}" placeholder="Module Alias"
                        endpoint="{{ htcms_admin_path('module/getModuleAlias') }}" display-field="alias" :min-chars="2">
                        <template #icon-left>
                            <i class="fa fa-link"></i>
                        </template>
                    </hc-auto-suggest>
                    <p class="{{$hintCss}}">For the type Module: the module to show. Type two letters to search the site's modules.</p>
                </div>

                <div class="space-y-2">
                    {!! FormHelper::label('module_tag', 'Module Tag', array('class' => $labelCss)) !!}
                    {!! FormHelper::input('text', 'module_tag', $module_tag, array('class' => $inputCss, 'maxlength' => 150)) !!}
                    <p class="{{$hintCss}}">For a theme or app that uses a tag instead of the module alias.</p>
                </div>

                <div class="space-y-2">
                    {!! FormHelper::label('menu_category', 'Menu Category', array('class' => $labelCss)) !!}
                    {!! FormHelper::input('text', 'menu_category', $menu_category, array('class' => $inputCss, 'maxlength' => 60, 'list' => 'menu_category_list', 'autocomplete' => 'off')) !!}
                    <datalist id="menu_category_list">
                        @foreach($menuCategories as $option)
                            <option value="{{$option}}"></option>
                        @endforeach
                    </datalist>
                    <p class="{{$hintCss}}">A name of your own to group items by.</p>
                </div>

                <div class="space-y-2">
                    {!! FormHelper::label('target_version', 'Target Version', array('class' => $labelCss)) !!}
                    {!! FormHelper::input('text', 'target_version', $target_version, array('class' => $inputCss, 'maxlength' => 50)) !!}
                    <p class="{{$hintCss}}">The app version the item is for. The website does not use it.</p>
                </div>

                <div class="flex items-center gap-3">
                    {!! FormHelper::checkbox('login_required', $login_required, array('class' => 'w-5 h-5 rounded text-blue-600 focus:ring-blue-500', 'value' => '1')) !!}
                    {!! FormHelper::label('login_required', 'Login Required', array('class' => 'text-sm font-medium text-slate-700')) !!}
                </div>

                <div class="flex items-center gap-3">
                    {!! FormHelper::checkbox('publish_status', $publish_status, array('class' => 'w-5 h-5 rounded text-blue-600 focus:ring-blue-500', 'value' => '1')) !!}
                    {!! FormHelper::label('publish_status', 'Published', array('class' => 'text-sm font-medium text-slate-700')) !!}
                </div>
            </div>

            <div
                class="px-8 py-6 bg-slate-50 border-t border-slate-100 flex flex-col sm:flex-row items-center justify-end gap-4">
                <a href="{{$backURL ?? request()->headers->get('referer')}}"
                    class="w-full sm:w-auto text-center px-6 py-4 text-xs font-black uppercase tracking-widest text-slate-600 bg-white border border-slate-200 rounded-xl hover:bg-slate-50 transition-colors order-2 sm:order-1">Cancel</a>
                <button type="submit" name="submit"
                    class="w-full sm:w-auto px-12 py-4 bg-blue-600 hover:bg-blue-700 text-white text-xs font-black uppercase tracking-widest rounded-xl shadow-xl shadow-blue-600/20 transition-all active:scale-95 flex items-center justify-center gap-2 order-1 sm:order-2">
                    <i class="fa fa-save opacity-50"></i>
                    Save
                </button>
            </div>
        </form>
    </div>

    @include(htcms_admin_get_view_path('common.validationerror-js'))

@endsection
