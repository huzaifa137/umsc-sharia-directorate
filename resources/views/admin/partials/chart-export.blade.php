{{-- Export menu that sits in a dashboard panel header: SVG, PNG and CSV of the chart in that panel.
     Wired by public/js/umsc-dashboard.js (data-export). $key = the chart key used by mount(). --}}
<div class="ud-export" data-export="{{ $key }}">
    <button type="button" class="ud-export__btn" data-export-toggle aria-haspopup="true" aria-expanded="false"
        title="Download this chart">
        <i class="bx bx-download" aria-hidden="true"></i><span>Export</span><i class="bx bx-chevron-down" aria-hidden="true"></i>
    </button>
    <div class="ud-export__menu" role="menu" hidden>
        <button type="button" role="menuitem" data-export-as="svg"><i class="bx bx-shape-polygon" aria-hidden="true"></i>Download SVG</button>
        <button type="button" role="menuitem" data-export-as="png"><i class="bx bx-image" aria-hidden="true"></i>Download PNG</button>
        <button type="button" role="menuitem" data-export-as="csv"><i class="bx bx-spreadsheet" aria-hidden="true"></i>Download CSV</button>
    </div>
</div>
