import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['from', 'to'];

    connect() {
        this.sync();
    }

    sync(event) {
        if (!this.hasFromTarget || !this.hasToTarget) {
            return;
        }

        const changed = event?.target;
        if (changed === this.fromTarget) {
            this.applyExclusion(this.fromTarget, this.toTarget);
        } else if (changed === this.toTarget) {
            this.applyExclusion(this.toTarget, this.fromTarget);
        } else {
            this.applyExclusion(this.fromTarget, this.toTarget);
            this.applyExclusion(this.toTarget, this.fromTarget);
        }
    }

    applyExclusion(source, target) {
        const selected = source.value;
        if (selected && target.value === selected) {
            target.value = '';
        }
        Array.from(target.options).forEach((opt) => {
            if (!opt.value) {
                return;
            }
            const isSame = selected !== '' && opt.value === selected;
            opt.disabled = isSame;
            opt.hidden = isSame;
        });
    }
}
