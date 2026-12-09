@php
    $lottieObj = app('HashtagCmsLayoutManager')->getFestivalObject();
    // Only festivals with a Lottie file get a player: an image-only festival just themes the body.
    $lottieObj = is_array($lottieObj) ? array_values(array_filter($lottieObj, fn ($f) => !empty($f['lottie']))) : [];

    $hasLottie = sizeof($lottieObj) >= 1;
@endphp
<script>
    let LottieHandler = {
        hideOnComplete: function (lottieRef, lottieObj) {
            if (lottieObj?.lottieHideOnComplete === true) {
                document.getElementById(lottieRef).addEventListener('frame', (frame)=> {
                    if(Math.round(frame.detail.seeker) === 100) {
                        frame.target.remove();
                    }
                });
            }

        }
    }
</script>
@if($hasLottie)
    <script src="https://unpkg.com/@dotlottie/player-component@latest/dist/dotlottie-player.mjs" type="module"></script>
    @foreach($lottieObj as $lottieO)
        @php
            $attributes = '';
            $styles = '';
            //loop controls autoplay: a true flag is a bare attribute, false is left out
            foreach ($lottieO['lottieAttributes'] as $key => $value) {
                if (is_bool($value)) {
                    $attributes .= ($value === true) ? e($key).' ' : '';
                } elseif ($value !== null && $value !== '') {
                    $attributes .= e($key).'="'.e($value).'" ';
                }
            }
            //loop through lottieStyles (zIndex is the CSS z-index)
            foreach ($lottieO['lottieStyles'] as $key => $value) {
                if ($value === null || $value === '') {
                    continue;
                }
                $cssKey = strtolower(preg_replace('/([a-z])([A-Z])/', '$1-$2', $key));
                $styles .= $cssKey.':'.$value.';';
            }
            $lottiePlayer = "lottiePlayer_".$lottieO['id'];
        @endphp
        <dotlottie-player id="{{$lottiePlayer}}" src="{{htcms_get_media($lottieO['lottie'])}}"
                {!! $attributes !!}
                style="{{$styles}}"></dotlottie-player>
        <script>
            LottieHandler.hideOnComplete("{!! $lottiePlayer !!}", {!! json_encode($lottieO) !!});
        </script>
    @endforeach
@endif