@php($validationErrors = ($errors ?? new \Illuminate\Support\ViewErrorBag)->getBag('default'))
@if(session('success_message') || session('status'))
    <div class="alert alert-success" role="status">{{ session('success_message') ?? session('status') }}</div>
@endif
@if(session('error') || $validationErrors->any())
    <div class="alert alert-error" role="alert" data-error-summary tabindex="-1">
        @if(session('error')) <p>{{ session('error') }}</p> @endif
        @if($validationErrors->any())
            <p><strong>راجع الحقول التالية</strong></p>
            <ul>
                @foreach($validationErrors->messages() as $field => $messages)
                    @foreach($messages as $message)
                        <li data-error-field="{{ $field }}">{{ $message }}</li>
                    @endforeach
                @endforeach
            </ul>
        @endif
    </div>
@endif
