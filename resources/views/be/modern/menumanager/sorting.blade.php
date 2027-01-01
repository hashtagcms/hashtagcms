@extends(htcms_admin_config('theme').'.index')

@section('content')
    <title-bar data-title="{!! htcms_get_module_name(request()->module_info) !!}"
               data-back-url="{{$backURL}}"
               data-show-copy="false"
               data-show-paste="false"
    ></title-bar>
    {{-- The sorter posts to "{data-controller-name}/updateIndex" and opens "{data-controller-name}/sort/{menu}". --}}
    <menu-sorter
            data-all-data="{{json_encode($data)}}"
            data-fields="{{json_encode($fields)}}"
            data-controller-name="{{request()->module_info->controller_name}}"
            data-groups="{{json_encode($groups)}}"
            data-group-name="{{$groupName}}"
            data-show-groups="{{count($groups) > 1 ? 'true' : 'false'}}"
    >
    </menu-sorter>
    @include(htcms_admin_get_view_path('common.validationerror-js'))
@endsection
