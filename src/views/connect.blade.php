@extends($layout)
@section('title', 'Connect phone')
@section($section)
    @if($breadcrumb = config('call-logger.connect_page.breadcrumb_component'))
        <x-dynamic-component :component="$breadcrumb" title="Connect Phone"
            :links="[['name' => 'Call Tracking'], ['name' => 'Connect Phone']]" />
    @endif
    <div class="{{ config('call-logger.connect_page.content_class') }}">
        @include('call-logger::partials.connect-body')
    </div>
@endsection
