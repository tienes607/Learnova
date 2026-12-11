@if (filament()->hasUnsavedChangesAlerts() && ! $action->isSchemaDisabled())
    <span
        hidden
        x-data="{
            index: @js($action->getNestingIndex()),
            initialData: null,
            unregister: null,
            restoreClose: null,
            init() {
                this.initialData = JSON.stringify(this.$wire.mountedActions[this.index].data)
                this.unregister = unsavedFormChanges.register(() => this.hasChanges())

                // Cancel, Escape, the backdrop and the close button all use the modal's close method.
                const modal = Alpine.$data(this.$el.closest('[aria-modal]'))
                const close = modal.close
                modal.close = (...args) => {
                    if (this.hasChanges()) {
                        unsavedFormChanges.ask(() => close.apply(modal, args))
                    } else {
                        close.apply(modal, args)
                    }
                }
                this.restoreClose = () => { modal.close = close }
            },
            destroy() {
                this.unregister?.()
                this.restoreClose?.()
            },
            hasChanges() {
                const action = this.$wire.mountedActions?.[this.index]
                return action && !this.$wire.__instance.effects.redirect &&
                    JSON.stringify(action.data) !== this.initialData
            },
        }"
    ></span>
@endif
