@props([
    'label' => '',
    'error' => '',
])

@php
  use Illuminate\Support\Str;
  $uid = $attributes->get('id') ?: 'wysiwyg_' . Str::random(6);
  $errId = $uid . '_error';
  $hasError = trim($error) !== '';

  // Tenant theme-aware button colors (fallback to indigo)
  // Prefer the same brand background class used elsewhere (e.g. $brandBg),
  // then fall back to theme tokens, then to indigo.
  $rawBgClass = $brandBg ?? ($theme['bg']['600'] ?? 'bg-indigo-600');
  $brandBgClass = $rawBgClass;

  // Derive a hover class by swapping shade 600 -> 700 when possible
  if (str_contains($rawBgClass, '-600')) {
      $brandBgHoverClass = 'hover:' . str_replace('-600', '-700', $rawBgClass);
  } else {
      $brandBgHoverClass = 'hover:bg-indigo-700';
  }
@endphp

<div {{ $attributes }} class="space-y-1" x-data="wysiwygComponent()" x-modelable="internalValue">
  @if ($label)
    <label class="mb-1 block text-sm font-medium text-gray-700">
      {{ $label }}
    </label>
  @endif

  @include('tenant.Back.components.ui-petit-label', ['kind' => 'リッチテキスト'])

  <div class="quill-wrapper relative flex min-h-[250px] flex-col">
    <div
      class="{{ $neutral['borderStrong'] ?? ($neutral['border'] ?? 'border-gray-300') }} flex-1 rounded-md border bg-white shadow-sm"
      style="min-height: 200px;" x-ref="editor">
    </div>
  </div>

  @if ($hasError)
    <p class="mt-1 text-sm text-red-600" id="{{ $errId }}" x-text="{{ $error }}"></p>
  @endif
</div>

<style>
  .quill-wrapper .ql-container {
    border-bottom-left-radius: 0.375rem;
    border-bottom-right-radius: 0.375rem;
    font-family: inherit;
  }

  .quill-wrapper .ql-toolbar {
    border-top-left-radius: 0.375rem;
    border-top-right-radius: 0.375rem;
    border-bottom: none;
  }

  .quill-wrapper .ql-editor {
    min-height: 200px;
  }

  /* Custom Button base styling; color comes from Tailwind utility classes added in JS */
  .ql-custom-button {
    display: inline-block;
    padding: 0.5rem 1rem;
    border-radius: 0.25rem;
    font-weight: 600;
    text-decoration: none !important;
  }
</style>

<script>
  document.addEventListener('alpine:init', () => {
    if (!Alpine.store('wysiwyg_registered')) {
      Alpine.data('wysiwygComponent', () => ({
        internalValue: '',
        quill: null,
        init() {
          // Extend Link blot to default to target='_blank'
          const Link = Quill.import('formats/link');
          class MyLink extends Link {
            static create(value) {
              const node = super.create(value);
              node.setAttribute('target', '_blank');
              node.setAttribute('rel', 'noopener noreferrer');
              return node;
            }
            static formats(node) {
              return node.getAttribute('href');
            }
          }
          Quill.register(MyLink, true);

          // Custom Button blot
          class ButtonBlot extends Link {
            static create(value) {
              const node = super.create(value);
              node.setAttribute('target', '_blank');
              node.setAttribute('rel', 'noopener noreferrer');
              node.classList.add(
                'ql-custom-button',
                @js($brandBgClass),
                @js($brandBgHoverClass),
                'text-white',
              );
              return node;
            }
            static formats(node) {
              return node.getAttribute('href');
            }
          }
          ButtonBlot.blotName = 'custom-button';
          ButtonBlot.tagName = 'a';
          Quill.register(ButtonBlot, true);

          this.quill = new Quill(this.$refs.editor, {
            theme: 'snow',
            bounds: this.$refs.editor,
            modules: {
              toolbar: {
                container: [
                  [{
                    'header': [1, 2, 3, false]
                  }],
                  ['bold', 'italic', 'underline', 'strike'],
                  [{
                    'list': 'ordered'
                  }, {
                    'list': 'bullet'
                  }],
                  ['link', 'image', 'custom-button'],
                  ['clean']
                ],
                handlers: {
                  'custom-button': function() {
                    const range = this.quill.getSelection();
                    if (!range) {
                      return;
                    }

                    // Two-field dialog: button label + URL
                    Swal.fire({
                      title: window.langs('lang.button_title') || 'Button',
                      html: `
 <div class="space-y-3 text-left">
 <div>
 <label class="text-xs text-gray-600 block mb-1">
 ${window.langs('lang.button_label') || 'Button text'}
 </label>
 <input id="swal-button-label" class="swal2-input" value="${
 this.quill.getText(range.index, range.length) || (window.Lang?.button ?? window.langs('lang.button') ?? 'Button')
 }">
 </div>
 <div>
 <label class="text-xs text-gray-600 block mb-1">
 ${window.langs('lang.button_url') || 'URL'}
 </label>
 <input id="swal-button-url" class="swal2-input" value="https://">
 </div>
 </div>
 `,
                      focusConfirm: false,
                      showCancelButton: true,
                      confirmButtonText: 'はい',
                      cancelButtonText: window.langs('Cancel'),
                      preConfirm: () => {
                        const labelEl = document.getElementById('swal-button-label');
                        const urlEl = document.getElementById('swal-button-url');
                        const label = labelEl?.value?.trim() || '';
                        const url = urlEl?.value?.trim() || '';

                        if (!label || !url) {
                          Swal.showValidationMessage(
                            window.langs('lang.input_error') ||
                            'Please enter both label and URL.',
                          );
                          return false;
                        }

                        return {
                          label,
                          url
                        };
                      },
                    }).then((result) => {
                      if (!result.isConfirmed || !result.value) {
                        return;
                      }

                      const {
                        label,
                        url
                      } = result.value;

                      if (range.length === 0) {
                        // No text selected → insert label and make it a button
                        this.quill.insertText(range.index, label, 'custom-button', url);
                        this.quill.setSelection(range.index + label.length, 0);
                      } else {
                        // Replace selected text with label, then apply button style
                        this.quill.deleteText(range.index, range.length);
                        this.quill.insertText(range.index, label, 'custom-button', url);
                        this.quill.setSelection(range.index + label.length, 0);
                      }
                    });
                  },
                  'image': function() {
                    const input = document.createElement('input');
                    input.setAttribute('type', 'file');
                    input.setAttribute('accept', 'image/*');
                    input.click();
                    input.onchange = () => {
                      const file = input.files[0];
                      if (/^image\//.test(file.type)) {
                        const reader = new FileReader();
                        reader.onload = (e) => {
                          const range = this.quill.getSelection();
                          this.quill.insertEmbed(range.index, 'image', e.target.result);
                        };
                        reader.readAsDataURL(file);
                      }
                    };
                  }
                }
              }
            }
          });

          // Add tooltip/icon for custom button - wrap in nextTick for safety
          this.$nextTick(() => {
            const buttonControl = this.$el.querySelector('.ql-custom-button');
            if (buttonControl) {
              buttonControl.innerHTML =
                '<svg viewBox="0 0 18 18"><rect class="ql-stroke" height="12" width="14" x="2" y="3"></rect><line class="ql-stroke" x1="5" x2="13" y1="9" y2="9"></line><line class="ql-stroke" x1="9" x2="9" y1="6" y2="12"></line></svg>';
              buttonControl.setAttribute('title', 'Insert Button');
            }
          });

          // Initial sync from model
          if (this.internalValue) {
            this.quill.root.innerHTML = this.internalValue;
          }

          this.quill.on('text-change', () => {
            let html = this.quill.root.innerHTML;
            if (html === '<p><br></p>') html = '';
            this.internalValue = html;
          });

          this.$watch('internalValue', (newVal) => {
            if (newVal !== this.quill.root.innerHTML) {
              this.quill.root.innerHTML = newVal || '';
            }
          });
        }
      }));
      Alpine.store('wysiwyg_registered', true);
    }
  });
</script>
