@if (filament()->hasUnsavedChangesAlerts())
    @vite('resources/js/unsaved-changes.js')

    <x-filament::modal
        id="discard-unsaved-changes"
        alert
        heading="Bỏ thay đổi chưa lưu?"
        description="Nếu tiếp tục, những thay đổi bạn vừa nhập sẽ bị mất."
        icon="heroicon-o-exclamation-triangle"
        icon-color="warning"
        :close-button="false"
        class="relative z-50"
        x-on:modal-closed="unsavedFormChanges.cancel()"
    >
        <x-slot name="footerActions">
            <x-filament::button color="gray" x-on:click="close()">
                Tiếp tục chỉnh sửa
            </x-filament::button>

            <x-filament::button color="danger" x-on:click="unsavedFormChanges.discard()">
                Bỏ thay đổi
            </x-filament::button>
        </x-slot>
    </x-filament::modal>
@endif
