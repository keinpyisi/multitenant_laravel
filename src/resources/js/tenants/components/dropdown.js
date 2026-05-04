export default function multiSelectDropdown(getSelectedRef, getOptions, prob = 3) {
  return {
    open: false,
    selected: [],

    getSelectedRef,
    getOptions,

    init() {
      this.syncSelected();
      this.$watch(
        () => this.getSelectedRef(),
        (val) => {
          this.syncSelected();
        },
        { deep: true },
      );
    },

    syncSelected() {
      const val = this.getSelectedRef();
      if (Array.isArray(val)) {
        this.selected = [...val];
      } else {
        this.selected = [];
      }
    },

    toggle(id) {
      const index = this.selected.indexOf(id);
      if (index === -1) {
        this.selected.push(id);
      } else {
        this.selected.splice(index, 1);
      }

      const external = this.getSelectedRef();
      if (Array.isArray(external)) {
        external.splice(0, external.length, ...this.selected);
      }
    },

    labelText() {
      if (!this.selected.length) return window.langs('lang.select_placeholder');
      const names = this.selected.slice(0, prob).map((id) => this.getOptions()[id] || `ID:${id}`);
      const suffix = this.selected.length > prob ? ` 他 ${this.selected.length - prob} 件` : '';
      return names.join(', ') + suffix;
    },
  };
}
