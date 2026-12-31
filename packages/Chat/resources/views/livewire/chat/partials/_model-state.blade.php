{{-- Shared model-picker state, spread inside an Alpine x-data object literal.
     $persistSelection: whether picking a model is remembered in localStorage (the dashboard does not). --}}
...window.ChatModules.modelPickerModule({ persistSelection: @js($persistSelection ?? false), ...@js(app(\Relaticle\Chat\Http\Presenters\ChatClient::class)->modelPicker(auth()->user())) }),
