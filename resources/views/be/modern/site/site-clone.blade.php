@extends(htcms_admin_config('theme').'.index')

@section('content')

    @php
        $title = htcms_get_module_name(request()->module_info) . " Copier";
    @endphp
    <title-bar data-title="{{$title}}"
               data-back-url="{{$backURL}}"
               data-show-copy="false"
               data-show-paste="false"
    ></title-bar>

    <div class="mt-8">
        <site-cloner
                data-all-sites="{{json_encode($siteInfo)}}"
                data-run-mode="{{json_encode($runMode ?? null)}}"
        >
        </site-cloner>
    </div>


@endsection
