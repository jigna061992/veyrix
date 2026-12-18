jQuery(document).ready(function() {
    oTable = {};
    initiateDataTable();
});

function initiateDataTable() {
    oTable = $('#tableList').DataTable({
        "responsive": true,
        "processing": true,
        "serverSide": true,
        "searchHighlight": true,
        "search": {
            "caseInsensitive": true
        },
        "ajax": {
            "url": BASEPATH + "/get-downline-report",
            "data": function(d) {
                d.paidsearch = $("#paidsearch").val();
                d.level = $("#level").val();
            }
        },
        "order": [
            [6, "desc"]
        ],
        "columns": [
            {
                data: 'id',
                name: 'id',
                render: function(data, type, full, meta) {
                    return meta.row + meta.settings._iDisplayStart + 1;
                },
                searchable: false
            },
        
            {
                data: 'name',
                name: 'name',
                render: function(data, type, full, meta) {
                    return data;
                },
                searchable: true
            },

            {
                data: 'sponsor',
                name: 'sponsor',
                render: function(data, type, full, meta) {
                    return data || '';
                },
                orderable: false,
                searchable: false
            },

            {
                data: 'activation_date',
                name: 'activation_date',
                render: function(data, type, full, meta) {
                    return data == null ? '' : data;
                },
                searchable: true
            },

            {
                data: 'self_investment',
                name: 'self_investment',
                render: function(data, type, full, meta) {
                    return '$' + data == null ? 0 : Math.round(data,2);
                },
                searchable: true
            },
            
            {
                data: 'isactive',
                name: 'isactive',
                render: function(data, type, full, meta) {
                    // explicit colours: the theme made the text the same colour as the badge
                    var base = 'display:inline-block;padding:.35em .75em;border-radius:6px;font-weight:700;font-size:.78rem;letter-spacing:.02em;';
                    if (data) {
                        return '<span class="badge" style="' + base + 'background:#22c55e;color:#0b1f4d;border:1px solid #16a34a;">Active</span>';
                    } else {
                        return '<span class="badge" style="' + base + 'background:#dc2626;color:#ffffff;border:1px solid #b91c1c;">InActive</span>';
                    }
                },
                searchable: false
            },

            {
                data: 'created_at',
                name: 'created_at',
                render: function(data, type, full, meta) {
                    return data;
                },
                searchable: true
            },
        ]
    });
}