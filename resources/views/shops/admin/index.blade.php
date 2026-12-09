@extends('adminlte::page')

@section('title', 'Manage Shop')

@section('content_header')
    <div class="row">
        <div class="col-md-8">
            <h1>Manage Shop</h1>
        </div>
        <div class="col-md-4 text-right">
            <button type="button" class="btn" style="background-color: #28a745; color: white; border: none;" data-toggle="modal" data-target="#addShopModal">
                <i class="fas fa-plus mr-2"></i>Add New Product
            </button>
        </div>
    </div>
@stop

@section('content')
    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show" role="alert" id="successAlert">
            <i class="fas fa-check-circle mr-2"></i>
            {{ session('success') }}
            <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                <span aria-hidden="true">&times;</span>
            </button>
        </div>
        <script>
            setTimeout(function() {
                var el = document.getElementById('successAlert');
                if (el) {
                    el.classList.remove('show');
                    setTimeout(function() { el.remove(); }, 150);
                }
            }, 3000);
        </script>
    @endif

    @if($errors->any())
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <i class="fas fa-exclamation-triangle mr-2"></i>
            <strong>Please fix the following errors:</strong>
            <ul class="mb-0 pl-3 mt-1">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
            <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                <span aria-hidden="true">&times;</span>
            </button>
        </div>
    @endif

    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Shop Products</h3>
        </div>
        <div class="card-body table-responsive">
            <table class="table table-striped table-hover" id="shopTable">
                <thead>
                    <tr>
                        <th>SI</th>
                        <th>Category</th>
                        <th>Product Name</th>
                        <th>Price</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Add Shop Modal -->
    <div class="modal fade" id="addShopModal" tabindex="-1" role="dialog" aria-labelledby="addShopModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-right" role="document">
            <div class="modal-content">
                <div class="modal-header" style="background-color: #28a745; color: white;">
                    <h5 class="modal-title text-center w-100" id="addShopModalLabel" style="font-size: 1.5rem;">Add New Product</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close" style="color: white; position: absolute; right: 1rem;">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <form action="{{ route('shops.admin.store') }}" method="POST" enctype="multipart/form-data" id="addShopForm">
                    @csrf
                    <div class="modal-body">
                        <div class="row">
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label for="add_category" style="color: #6c757d; font-size: 16px; font-weight: 600 !important;">Category <span class="text-danger">*</span></label>
                                    <select class="form-control" id="add_category" name="category" required>
                                        <option value="">-- Select Category --</option>
                                        @foreach($categories as $cat)
                                            <option value="{{ $cat }}">{{ $cat }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label for="add_product_name" style="color: #6c757d; font-size: 16px; font-weight: 600 !important;">Product Name <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control" id="add_product_name" name="product_name" placeholder="Enter product name" required>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label for="add_price" style="color: #6c757d; font-size: 16px; font-weight: 600 !important;">Price <span class="text-danger">*</span></label>
                                    <input type="number" step="0.01" class="form-control" id="add_price" name="price" placeholder="0.00" required>
                                </div>
                            </div>
                        </div>

                        <div class="form-group">
                            <label for="add_description" style="color: #6c757d; font-size: 16px; font-weight: 600 !important;">Description</label>
                            <textarea class="form-control summernote" id="add_description" name="description" rows="4" placeholder="Enter product description"></textarea>
                        </div>

                        <div class="form-group">
                            <label style="color: #6c757d; font-size: 16px; font-weight: 600 !important;">Product Colors</label>
                            <div id="add_colors_container">
                                <div class="color-row mb-2">
                                    <div class="row">
                                        <div class="col-md-5">
                                            <input type="text" class="form-control" name="colors[0][color_name]" placeholder="Color Name (e.g., Pink, Blue)">
                                        </div>
                                        <div class="col-md-5">
                                            <div class="custom-file">
                                                <input type="file" class="custom-file-input" name="colors[0][image]" accept="image/*">
                                                <label class="custom-file-label">Choose color image</label>
                                            </div>
                                        </div>
                                        <div class="col-md-2">
                                            <button type="button" class="btn btn-danger btn-sm" onclick="removeAddColorRow(this)" style="display: none;">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <button type="button" class="btn btn-sm btn-info mt-2" id="add_color_btn" onclick="addNewColorRow(); event.preventDefault(); event.stopPropagation(); return false;">
                                <i class="fas fa-plus mr-1"></i>Add Color
                            </button>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="submit" class="btn" style="background-color: #28a745; color: white; border: none;">
                            <i class="fas fa-save mr-2"></i>Save Product
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Edit Shop Modal (shared, populated dynamically via AJAX) -->
    <div class="modal fade" id="editShopModal" tabindex="-1" role="dialog" aria-labelledby="editShopModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-right" role="document">
            <div class="modal-content">
                <div class="modal-header" style="background-color: #28a745; color: white;">
                    <h5 class="modal-title text-center w-100" id="editShopModalLabel" style="font-size: 1.5rem;">Edit Product</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close" style="color: white; position: absolute; right: 1rem;">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <form action="" method="POST" enctype="multipart/form-data" id="editShopForm">
                    @csrf
                    @method('PUT')
                    <div class="modal-body">
                        <div class="row">
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label for="edit_category" style="color: #6c757d; font-size: 16px; font-weight: 600 !important;">Category <span class="text-danger">*</span></label>
                                    <select class="form-control" id="edit_category" name="category" required>
                                        <option value="">-- Select Category --</option>
                                        @foreach($categories as $cat)
                                            <option value="{{ $cat }}">{{ $cat }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label for="edit_product_name" style="color: #6c757d; font-size: 16px; font-weight: 600 !important;">Product Name <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control" id="edit_product_name" name="product_name" value="" required>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label for="edit_price" style="color: #6c757d; font-size: 16px; font-weight: 600 !important;">Price <span class="text-danger">*</span></label>
                                    <input type="number" step="0.01" class="form-control" id="edit_price" name="price" value="" required>
                                </div>
                            </div>
                        </div>

                        <div class="form-group">
                            <label for="edit_description" style="color: #6c757d; font-size: 16px; font-weight: 600 !important;">Description</label>
                            <textarea class="form-control summernote" id="edit_description" name="description" rows="4"></textarea>
                        </div>

                        <div class="form-group">
                            <label style="color: #6c757d; font-size: 16px; font-weight: 600 !important;">Product Colors</label>
                            <div id="edit_colors_container"></div>
                            <button type="button" class="btn btn-sm btn-info mt-2" onclick="addEditColorRow()">
                                <i class="fas fa-plus mr-1"></i>Add Color
                            </button>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="submit" class="btn" style="background-color: #28a745; color: white; border: none;">
                            <i class="fas fa-save mr-2"></i>Update Product
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- View Shop Modal -->
    <div class="modal fade" id="viewShopModal" tabindex="-1" role="dialog" aria-labelledby="viewShopModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered" role="document">
            <div class="modal-content" style="border:none;border-radius:16px;overflow:hidden;box-shadow:0 25px 60px rgba(0,0,0,0.3);">
                <div style="display:flex;background:linear-gradient(135deg,#2a1774,#401ce6);">
                    <div style="flex:0 0 300px;padding:24px;display:flex;align-items:center;justify-content:center;">
                        <img id="viewShopImage" src="" alt="" style="width:100%;height:200px;object-fit:contain;border-radius:10px;background:rgba(255,255,255,0.1);padding:8px;display:none;">
                        <div id="viewShopNoImage" style="width:100%;height:200px;display:flex;align-items:center;justify-content:center;background:rgba(255,255,255,0.05);border-radius:10px;color:rgba(255,255,255,0.3);font-size:0.85rem;">No Image</div>
                    </div>
                    <div style="flex:1;padding:24px 24px 24px 4px;display:flex;flex-direction:column;justify-content:center;">
                        <div style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:10px;align-self:flex-start;">
                            <span id="viewShopCategory" style="display:inline-block;background:rgba(255,255,255,0.15);backdrop-filter:blur(8px);color:#fff;font-size:0.7rem;font-weight:700;text-transform:uppercase;letter-spacing:0.5px;padding:3px 12px;border-radius:50px;border:1px solid rgba(255,255,255,0.25);"></span>
                            <span id="viewShopPrice" style="display:inline-block;background:rgba(255,215,0,0.2);backdrop-filter:blur(8px);color:#ffd700;font-size:0.85rem;font-weight:700;padding:3px 12px;border-radius:50px;border:1px solid rgba(255,215,0,0.3);"></span>
                        </div>
                        <h2 id="viewShopModalLabel" style="font-size:1.2rem;font-weight:700;color:#fff;margin:0 0 8px 0;line-height:1.4;text-shadow:0 2px 6px rgba(0,0,0,0.3);"></h2>
                    </div>
                    <button type="button" data-dismiss="modal" style="position:absolute;top:10px;right:12px;width:30px;height:30px;border-radius:50%;border:none;background:rgba(0,0,0,0.25);color:#fff;font-size:1.2rem;display:flex;align-items:center;justify-content:center;cursor:pointer;opacity:0.7;">&times;</button>
                </div>
                <div style="max-height:40vh;overflow-y:auto;padding:20px 28px 24px;background:#fafbfc;">
                    <div id="viewShopDescription" style="font-size:0.95rem;line-height:1.85;color:#374151;"></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Delete Shop Modal -->
    <div class="modal fade" id="deleteShopModal" tabindex="-1" role="dialog" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered" role="document">
            <div class="modal-content" style="border:none;border-radius:16px;box-shadow:0 20px 60px rgba(0,0,0,0.2);">
                <div class="modal-body text-center" style="padding:40px 32px 32px;">
                    <div style="width:64px;height:64px;border-radius:50%;background:#fff0f0;display:flex;align-items:center;justify-content:center;margin:0 auto 16px;">
                        <i class="fas fa-trash-alt" style="font-size:1.5rem;color:#e74c3c;"></i>
                    </div>
                    <h5 style="font-weight:700;color:#212529;margin-bottom:8px;">Delete Product</h5>
                    <p style="color:#6c757d;font-size:0.9rem;margin-bottom:24px;">Are you sure you want to delete this product? This action cannot be undone.</p>
                    <div style="display:flex;gap:10px;justify-content:center;">
                        <button type="button" id="confirmDeleteShopBtn" class="btn" style="background:#e74c3c;color:#fff;font-weight:600;padding:8px 24px;border-radius:8px;">Delete</button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Image Preview Modal -->
    <div class="modal fade" id="imagePreviewModal" tabindex="-1" role="dialog" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered" role="document" style="max-width:600px;">
            <div class="modal-content" style="border:none;border-radius:12px;overflow:hidden;box-shadow:0 20px 60px rgba(0,0,0,0.3);">
                <div class="modal-body" style="padding:0;background:#000;">
                    <img id="imagePreviewSrc" src="" alt="Preview" style="width:100%;height:auto;display:block;">
                </div>
            </div>
        </div>
    </div>
@stop

@section('css')
<link href="https://cdn.jsdelivr.net/npm/summernote@0.8.18/dist/summernote-lite.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap4.min.css">
<style>
    .modal-right {
        margin-right: 0;
        margin-left: auto;
        margin-top: 0;
    }
    @media (min-width: 576px) {
    #shopTable th,
    #shopTable td {
        border-left: 1px solid #dee2e6 !important;
        border-bottom: 1px solid #dee2e6 !important;
    }
    .modal-right {
            margin-right: 0;
            margin-left: auto;
            margin-top: 0;
        }
    }
    .modal-dialog {
        margin-top: 0;
    }
</style>
@stop

@section('js')
<script src="https://cdn.jsdelivr.net/npm/summernote@0.8.18/dist/summernote-lite.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap4.min.js"></script>
<script>
    // Function to add new color row (defined outside document.ready for global access)
    function addNewColorRow() {
        let container = $('#add_colors_container');
        let colorCount = container.find('.color-row').length;
        let newRow = `
            <div class="color-row mb-2">
                <div class="row">
                    <div class="col-md-5">
                        <input type="text" class="form-control" name="colors[${colorCount}][color_name]" placeholder="Color Name (e.g., Pink, Blue)">
                    </div>
                    <div class="col-md-5">
                        <div class="custom-file">
                            <input type="file" class="custom-file-input" name="colors[${colorCount}][image]" accept="image/*">
                            <label class="custom-file-label">Choose color image</label>
                        </div>
                    </div>
                    <div class="col-md-2">
                        <button type="button" class="btn btn-danger btn-sm" onclick="removeAddColorRow(this)">
                            <i class="fas fa-trash"></i>
                        </button>
                    </div>
                </div>
            </div>
        `;
        container.append(newRow);
        updateRemoveButtons(container);
    }

    function removeAddColorRow(btn) {
        let row = $(btn).closest('.color-row');
        if (row) row.remove();
        let container = document.getElementById('add_colors_container');
        if (container) {
            updateRemoveButtons(container);
            reindexColorRows(container);
        }
    }

    function updateRemoveButtons(container) {
        let rows = $(container).find('.color-row');
        rows.each(function() {
            let removeBtn = $(this).find('button[onclick*="remove"]');
            if (rows.length > 1) {
                removeBtn.show();
            } else {
                removeBtn.hide();
            }
        });
    }

    function reindexColorRows(container) {
        let rows = $(container).find('.color-row');
        rows.each(function(index) {
            $(this).find('input[name*="[id]"]').attr('name', 'colors[' + index + '][id]');
            $(this).find('input[name*="[existing_image]"]').attr('name', 'colors[' + index + '][existing_image]');
            $(this).find('input[name*="[color_name]"]').attr('name', 'colors[' + index + '][color_name]');
            $(this).find('input[name*="[image]"]').attr('name', 'colors[' + index + '][image]');
        });
    }

    $(document).ready(function() {
        let table = $('#shopTable').DataTable({
            "processing": true,
            "serverSide": false,
            "ajax": {
                "url": "{{ route('shops.admin.data') }}",
                "type": "GET",
                "cache": false
            },
            "columns": [
                { "data": null, "name": "SI" },
                { "data": "category" },
                { "data": "product_name" },
                { "data": "price" },
                { "data": "id" }
            ],
            "columnDefs": [
                {
                    "targets": 0,
                    "orderable": false
                },
                {
                    "targets": 4,
                    "orderable": false,
                    "render": function(data, type, row) {
                        let viewBtn = '<button type="button" class="btn btn-sm btn-info view-shop-btn" data-id="' + data + '" title="View"><i class="fas fa-eye"></i></button> ';
                        let editBtn = '<button type="button" class="btn btn-sm btn-warning edit-shop-btn" data-id="' + data + '" title="Edit"><i class="fas fa-edit"></i></button> ';
                        let deleteBtn = '<button type="button" class="btn btn-sm btn-danger delete-shop-btn" data-id="' + data + '" title="Delete"><i class="fas fa-trash"></i></button>';
                        return viewBtn + editBtn + deleteBtn;
                    }
                }
            ],
            "pageLength": 10,
            "order": []
        });

        // Re-number SI column after each draw
        table.on('draw.dt', function() {
            var api = $(this).DataTable();
            var pageInfo = api.page.info();
            var rows = api.rows({page: 'current', order: 'current'}).nodes();
            $(rows).each(function(i) {
                $('td:eq(0)', this).text(pageInfo.start + i + 1);
            });
        });

        // Handle view button click
        $(document).on('click', '.view-shop-btn', function() {
            let shopId = $(this).data('id');
            $.ajax({
                url: '/admin/shops/' + shopId + '/show',
                type: 'GET',
                success: function(shop) {
                    $('#viewShopModalLabel').text(shop.product_name);
                    $('#viewShopCategory').text(shop.category);
                    $('#viewShopPrice').text(shop.price);
                    $('#viewShopDescription').html(shop.description || 'No description available.');
                    if (shop.image) {
                        $('#viewShopImage').attr('src', shop.image).show();
                        $('#viewShopNoImage').hide();
                    } else {
                        $('#viewShopImage').hide();
                        $('#viewShopNoImage').show();
                    }
                    $('#viewShopModal').modal('show');
                },
                error: function() {
                    alert('Failed to load shop product details.');
                }
            });
        });

        // Handle edit button click — fetch product details and populate shared edit modal
        $(document).on('click', '.edit-shop-btn', function() {
            let shopId = $(this).data('id');
            $.ajax({
                url: '/admin/shops/' + shopId + '/show',
                type: 'GET',
                success: function(shop) {
                    $('#editShopForm').attr('action', '/admin/shops/' + shop.id);
                    $('#edit_category').val(shop.category || '');
                    $('#edit_product_name').val(shop.product_name || '');
                    $('#edit_price').val(shop.price ?? '');
                    if (typeof $.fn.summernote === 'function' && $('#edit_description').data('summernote')) {
                        $('#edit_description').summernote('code', shop.description || '');
                    } else {
                        $('#edit_description').val(shop.description || '');
                    }

                    let $colorsContainer = $('#edit_colors_container');
                    $colorsContainer.empty();
                    if (Array.isArray(shop.colors)) {
                        shop.colors.forEach(function(color) {
                            addEditColorRow(color);
                        });
                    }

                    $('#editShopModal').modal('show');
                },
                error: function() {
                    alert('Failed to load shop product details.');
                }
            });
        });

        // Handle delete button click
        $(document).on('click', '.delete-shop-btn', function() {
            let shopId = $(this).data('id');
            $('#confirmDeleteShopBtn').data('shop-id', shopId);
            $('#deleteShopModal').modal('show');
        });

        // Handle confirm delete
        $(document).on('click', '#confirmDeleteShopBtn', function() {
            let shopId = $(this).data('shop-id');
            $.ajax({
                url: '/admin/shops/' + shopId,
                type: 'DELETE',
                headers: {
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                },
                success: function(response) {
                    $('#deleteShopModal').modal('hide');
                    location.reload();
                },
                error: function(error) {
                    alert('Error deleting product!');
                }
            });
        });

        // Sync Summernote content to underlying textareas on form submit
        $(document).on('submit', 'form', function() {
            $(this).find('.summernote').each(function() {
                if ($(this).data('summernote')) {
                    $(this).val($(this).summernote('code'));
                }
            });
        });

        // Reload table when modal is closed
        $(document).on('hidden.bs.modal', '.modal', function() {
            if($(this).attr('id') === 'addShopModal') {
                table.ajax.reload();
                document.getElementById('addShopForm').reset();
                if (typeof $.fn.summernote === 'function' && $('#add_description').data('summernote')) {
                    $('#add_description').summernote('reset');
                }
            }
        });
    });

    // Custom file input label update (delegated for dynamic elements)
    $(document).on('change', 'input[type="file"]', function(e) {
        let fileName = e.target.files[0]?.name || 'Choose file';
        let label = e.target.nextElementSibling;
        if(label) label.textContent = fileName;
    });

    // Initialize Summernote editor
    if (typeof $.fn.summernote === 'function') {
        $('.summernote').summernote({
            height: 200,
            toolbar: [
                ['style', ['style']],
                ['font', ['bold', 'underline', 'clear']],
                ['fontname', ['fontname']],
                ['color', ['color']],
                ['para', ['ul', 'ol', 'paragraph']],
                ['table', ['table']],
                ['insert', ['link', 'picture', 'video']],
                ['view', ['fullscreen', 'codeview', 'help']]
            ]
        });
    }

    // Global functions for edit modal color rows
    function addEditColorRow(color) {
        let $container = $('#edit_colors_container');
        let index = $container.find('.color-row').length;

        let $row = $('<div>', { class: 'color-row mb-2' });
        if (color && color.id) {
            $row.append($('<input>', { type: 'hidden', name: 'colors[' + index + '][id]', value: color.id }));
        }
        if (color && color.existing_image) {
            $row.append($('<input>', { type: 'hidden', name: 'colors[' + index + '][existing_image]', value: color.existing_image }));
        }

        let $cols = $('<div>', { class: 'row' });
        let $nameCol = $('<div>', { class: 'col-md-5' }).append(
            $('<input>', {
                type: 'text',
                class: 'form-control',
                name: 'colors[' + index + '][color_name]',
                placeholder: 'Color Name (e.g., Pink, Blue)',
                value: color && color.color_name ? color.color_name : ''
            })
        );

        let $fileGroup = $('<div>', { class: 'custom-file' }).append(
            $('<input>', { type: 'file', class: 'custom-file-input', name: 'colors[' + index + '][image]', accept: 'image/*' }),
            $('<label>', { class: 'custom-file-label', text: 'Choose color image' })
        );
        let $imageCol = $('<div>', { class: 'col-md-5' }).append($fileGroup);
        if (color && color.image_url) {
            let $small = $('<small>', { class: 'd-block text-muted mt-1', text: 'Current: ' }).append(
                $('<a>', { href: color.image_url, target: '_blank', text: 'View' })
            );
            $imageCol.append($small);
        }

        let $btnCol = $('<div>', { class: 'col-md-2' }).append(
            $('<button>', {
                type: 'button',
                class: 'btn btn-danger btn-sm',
                onclick: 'removeEditColorRow(this)'
            }).append($('<i>', { class: 'fas fa-trash' }))
        );

        $cols.append($nameCol, $imageCol, $btnCol);
        $row.append($cols);
        $container.append($row);
    }

    function removeEditColorRow(btn) {
        let row = btn.closest('.color-row');
        if (row) row.remove();
        let container = document.getElementById('edit_colors_container');
        if (container) {
            reindexColorRows(container);
        }
    }


</script>
@stop
