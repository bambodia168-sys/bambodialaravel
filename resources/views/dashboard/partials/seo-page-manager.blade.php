  <section class="panel" style="margin-top:20px">
    <div class="panel-head">
      <div><h2>Page SEO overrides <span class="count">{{ $pages->total() }}</span></h2>
        <p>English is the fallback for most pages. Overrides change real HTML metadata, not the visible page heading.</p></div>
      <button type="button" class="btn primary compact" data-modal-open="seo-add">
        <x-icon name="plus" size="16"/> Add
      </button>
    </div>
    <form method="get" action="{{ route('dashboard.seo-settings') }}" class="seo-filter">
      <input type="hidden" name="tab" value="pages">
      <label>Search overrides <input name="q" value="{{ $search }}" placeholder="Path or title"></label>
      <label>Language <select name="language"><option value="">All languages</option>
        @foreach(\App\Models\SiteLanguage::CATALOG as $code=>$name)<option value="{{ $code }}" @selected($language===$code)>{{ $name }}</option>@endforeach
      </select></label>
      <button class="btn subtle" type="submit">Filter</button>
    </form>
    <div class="table-scroll">
      <table class="data-table">
        <thead><tr><th>Path</th><th>Language</th><th>Search title</th><th>Status</th><th>Action</th></tr></thead>
        <tbody>
          @forelse($pages as $page)
            <tr>
              <td class="mono">{{ $page->path }}</td>
              <td>{{ strtoupper($page->locale) }}</td>
              <td>{{ $page->title }}</td>
              <td><span class="role-pill">{{ $page->is_active?($page->is_indexable?'Index':'Noindex'):'Inactive' }}</span></td>
              <td>
                <x-row-action-menu :id="'seo-page-'.$page->id" :label="$page->title">
                  <button type="button" data-modal-open="seo-edit-{{ $page->id }}"><x-icon name="pencil" size="16"/> Edit</button>
                  <form method="post" action="{{ route('dashboard.seo.pages.destroy',$page) }}">
                    @csrf @method('DELETE')
                    <button type="submit"><x-icon name="trash-2" size="16"/> Delete</button>
                  </form>
                </x-row-action-menu>
                <dialog class="config-dialog wide-dialog" id="seo-edit-{{ $page->id }}">
                  <form method="post" action="{{ route('dashboard.seo.pages.update',$page) }}">
                    @csrf @method('PATCH')
                    <h2>Edit SEO override</h2>
                    @include('dashboard.partials.site-seo-fields',['seoEntry'=>$page])
                    <div class="dialog-actions"><button type="button" data-modal-close class="btn subtle">Cancel</button><button type="submit" class="btn primary">Save</button></div>
                  </form>
                </dialog>
              </td>
            </tr>
          @empty
            <tr><td colspan="5" class="empty-cell">No matching overrides. Public pages use generated metadata or global defaults.</td></tr>
          @endforelse
        </tbody>
      </table>
    </div>
    <x-pagination :paginator="$pages"/>
  </section>
  <datalist id="seo-priority-paths">
    @foreach(\App\Support\SeoManager::PRIORITY_PAGES as $path=>$label)<option value="{{ $path }}">{{ $label }}</option>@endforeach
  </datalist>
  <dialog class="config-dialog wide-dialog" id="seo-add">
    <form method="post" action="{{ route('dashboard.seo.pages.store') }}">
      @csrf
      <h2>Add SEO override</h2>
      @include('dashboard.partials.site-seo-fields')
      <div class="dialog-actions"><button type="button" class="btn subtle" data-modal-close>Cancel</button><button class="btn primary" type="submit">Add</button></div>
    </form>
  </dialog>
