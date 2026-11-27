import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['list', 'prototype', 'row', 'position', 'addButton', 'removeButton'];

    static values = {
        index: Number,
        min: { type: Number, default: 1 },
        max: { type: Number, default: 10 },
    };

    connect() {
        this.refresh();
    }

    add(event) {
        event.preventDefault();

        if (this.rowTargets.length >= this.maxValue) {
            return;
        }

        const html = this.prototypeTarget.innerHTML.replace(/__name__/g, String(this.indexValue));
        const fragment = document.createRange().createContextualFragment(html);

        this.listTarget.appendChild(fragment);
        this.indexValue = this.indexValue + 1;
        this.refresh();
    }

    remove(event) {
        event.preventDefault();

        if (this.rowTargets.length <= this.minValue) {
            return;
        }

        const row = event.target.closest('[data-form-collection-target="row"]');

        if (row) {
            row.remove();
        }

        this.refresh();
    }

    refresh() {
        this.positionTargets.forEach((position, index) => {
            position.textContent = String(index + 1);
        });

        if (this.hasAddButtonTarget) {
            this.addButtonTarget.disabled = this.rowTargets.length >= this.maxValue;
        }

        this.removeButtonTargets.forEach((button) => {
            button.disabled = this.rowTargets.length <= this.minValue;
        });
    }
}
