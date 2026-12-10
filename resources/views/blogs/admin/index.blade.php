@extends('adminlte::page')

@section('title', 'Manage Blogs')

@section('content_header')
    <div class="row">
        <div class="col-md-8">
            <h1>Manage Blogs</h1>
        </div>
        <div class="col-md-4 text-right">
            <button type="button" class="btn" style="background-color: #28a745; color: white; border: none;" data-toggle="modal" data-target="#addBlogModal">
                <i class="fas fa-plus mr-2"></i>Add New Blog
            </button>
        </div>
    </div>
@endsection

@section('content')
    @if ($errors->any())
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <h5><i class="fas fa-exclamation-circle mr-2"></i>Validation Errors</h5>
            <ul class="mb-0">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
            <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                <span aria-hidden="true">&times;</span>
            </button>
        </div>
        <script>
            document.addEventListener('DOMContentLoaded', function() {
                if (typeof $ !== 'undefined') {
                    $('#addBlogModal').modal('show');
                }
            });
        </script>
    @endif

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

    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Blog Articles List</h3>
        </div>
        <div class="card-body table-responsive">
            @if(true)
                <table class="table table-striped table-hover" id="blogsTable">
                    <thead>
                        <tr>
                            <th>SI</th>
                            <th>Title</th>
                            <th>Category</th>
                            <th>Image</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                    </tbody>
                </table>
            @endif
        </div>
    </div>

    <!-- Add Blog Modal -->
    <div class="modal fade" id="addBlogModal" tabindex="-1" role="dialog" aria-labelledby="addBlogModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-right" role="document">
            <div class="modal-content">
                <div class="modal-header" style="background-color: #28a745; color: white;">
                    <h5 class="modal-title text-center w-100" id="addBlogModalLabel" style="font-size: 1.5rem;">Add New Blog Article</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close" style="color: white; position: absolute; right: 1rem;">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <form action="{{ route('blogs.admin.store') }}" method="POST" enctype="multipart/form-data" id="addBlogForm">
                    @csrf
                    <div class="modal-body">
                        <div class="row">
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label for="category_id" style="color: #6c757d; font-size: 16px; font-weight: 600 !important;">Category <span class="text-danger">*</span></label>
                                    <select class="form-control" id="category_id" name="category_id" required onchange="loadSubCategories(this.value, 'sub_category_id')">
                                        <option value="">-- Select Category --</option>
                                        @foreach($categories as $category)
                                            <option value="{{ $category->id }}" {{ old('category_id') == $category->id ? 'selected' : '' }}>{{ $category->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>

                            <div class="col-md-4">
                                <div class="form-group">
                                    <label for="sub_category_id" style="color: #6c757d; font-size: 16px; font-weight: 600 !important;">Sub Category</label>
                                    <select class="form-control" id="sub_category_id" name="sub_category_id">
                                        <option value="">-- Select Sub Category --</option>
                                    </select>
                                </div>
                            </div>

                            <div class="col-md-4">
                                <div class="form-group">
                                    <label for="title" style="color: #6c757d; font-size: 16px; font-weight: 600 !important;">Blog Title <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control" id="title" name="title" placeholder="Enter blog title" value="{{ old('title') }}" required>
                                </div>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label for="image" style="color: #6c757d; font-size: 16px; font-weight: 600 !important;">Featured Image</label>
                                    <div class="input-group">
                                        <div class="custom-file">
                                            <input type="file" class="custom-file-input" id="image" name="image" accept="image/*">
                                            <label class="custom-file-label" for="image">Choose file</label>
                                        </div>
                                    </div>
                                    <small class="form-text text-muted">PNG, JPG, GIF, WebP (Max: 10MB)</small>
                                </div>
                            </div>
                        </div>

                        <div class="form-group">
                            <label for="description" style="color: #6c757d; font-size: 16px; font-weight: 600 !important;">Description <span class="text-danger">*</span></label>
                            <textarea class="form-control ckeditor-field" id="description" name="description" rows="5" placeholder="Enter blog description">{{ old('description') }}</textarea>
                        </div>

                        <hr>
                        <h5 style="color: #6c757d; font-size: 16px; font-weight: 600 !important;">SEO Settings</h5>

                        <div class="row">
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label for="meta_title" style="color: #6c757d; font-size: 16px; font-weight: 600 !important;">Meta Title</label>
                                    <input type="text" class="form-control" id="meta_title" name="meta_title" placeholder="Enter meta title" value="{{ old('meta_title') }}">
                                </div>
                            </div>

                            <div class="col-md-6">
                                <div class="form-group">
                                    <label for="meta_keywords" style="color: #6c757d; font-size: 16px; font-weight: 600 !important;">Meta Keywords</label>
                                    <input type="text" class="form-control" id="meta_keywords" name="meta_keywords" placeholder="Enter meta keywords (comma separated)" value="{{ old('meta_keywords') }}">
                                </div>
                            </div>
                        </div>

                        <div class="form-group">
                            <label for="meta_description" style="color: #6c757d; font-size: 16px; font-weight: 600 !important;">Meta Description</label>
                            <textarea class="form-control" id="meta_description" name="meta_description" rows="3" placeholder="Enter meta description">{{ old('meta_description') }}</textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="submit" class="btn" style="background-color: #28a745; color: white; border: none;">
                            <i class="fas fa-save mr-2"></i>Create Blog
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Edit Blog Modal (shared, populated dynamically via AJAX) -->
    <div class="modal fade" id="editBlogModal" tabindex="-1" role="dialog" aria-labelledby="editBlogModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-right" role="document">
            <div class="modal-content">
                <div class="modal-header" style="background-color: #28a745; color: white;">
                    <h5 class="modal-title text-center w-100" id="editBlogModalLabel" style="font-size: 1.5rem;">Edit Blog Article</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close" style="color: white; position: absolute; right: 1rem;">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <form action="" method="POST" enctype="multipart/form-data" id="editBlogForm">
                    @csrf
                    @method('PUT')
                    <div class="modal-body">
                        <div class="row">
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label for="edit_category_id" style="color: #6c757d; font-size: 16px; font-weight: 600 !important;">Category <span class="text-danger">*</span></label>
                                    <select class="form-control" id="edit_category_id" name="category_id" required onchange="loadSubCategories(this.value, 'edit_sub_category_id')">
                                        <option value="">-- Select Category --</option>
                                        @foreach($categories as $category)
                                            <option value="{{ $category->id }}">{{ $category->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>

                            <div class="col-md-4">
                                <div class="form-group">
                                    <label for="edit_sub_category_id" style="color: #6c757d; font-size: 16px; font-weight: 600 !important;">Sub Category</label>
                                    <select class="form-control" id="edit_sub_category_id" name="sub_category_id">
                                        <option value="">-- Select Sub Category --</option>
                                    </select>
                                </div>
                            </div>

                            <div class="col-md-4">
                                <div class="form-group">
                                    <label for="edit_title" style="color: #6c757d; font-size: 16px; font-weight: 600 !important;">Blog Title <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control" id="edit_title" name="title" value="" required>
                                </div>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label for="edit_image" style="color: #6c757d; font-size: 16px; font-weight: 600 !important;">Featured Image</label>
                                    <div class="input-group">
                                        <div class="custom-file">
                                            <input type="file" class="custom-file-input" id="edit_image" name="image" accept="image/*">
                                            <label class="custom-file-label" for="edit_image">Choose file</label>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="row" id="editCurrentImageWrapper" style="display: none;">
                            <div class="col-md-12">
                                <div class="mb-3">
                                    <small class="d-block text-muted mb-2">Current image:</small>
                                    <img id="editCurrentImage" src="" alt="" class="img-fluid" style="max-height: 150px;">
                                </div>
                            </div>
                        </div>

                        <div class="form-group">
                            <label for="edit_description" style="color: #6c757d; font-size: 16px; font-weight: 600 !important;">Description <span class="text-danger">*</span></label>
                            <textarea class="form-control ckeditor-field" id="edit_description" name="description" rows="5"></textarea>
                        </div>

                        <hr>
                        <h5 style="color: #6c757d; font-size: 16px; font-weight: 600 !important;">SEO Settings</h5>

                        <div class="row">
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label for="edit_meta_title" style="color: #6c757d; font-size: 16px; font-weight: 600 !important;">Meta Title</label>
                                    <input type="text" class="form-control" id="edit_meta_title" name="meta_title" value="" placeholder="Enter meta title">
                                </div>
                            </div>

                            <div class="col-md-6">
                                <div class="form-group">
                                    <label for="edit_meta_keywords" style="color: #6c757d; font-size: 16px; font-weight: 600 !important;">Meta Keywords</label>
                                    <input type="text" class="form-control" id="edit_meta_keywords" name="meta_keywords" value="" placeholder="Enter meta keywords (comma separated)">
                                </div>
                            </div>
                        </div>

                        <div class="form-group">
                            <label for="edit_meta_description" style="color: #6c757d; font-size: 16px; font-weight: 600 !important;">Meta Description</label>
                            <textarea class="form-control" id="edit_meta_description" name="meta_description" rows="3" placeholder="Enter meta description"></textarea>
                        </div>

                    </div>
                    <div class="modal-footer">
                        <button type="submit" class="btn" style="background-color: #28a745; color: white; border: none;">
                            <i class="fas fa-save mr-2"></i>Update Blog
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- View Blog Modal -->
    <div class="modal fade" id="viewBlogModal" tabindex="-1" role="dialog" aria-labelledby="viewBlogModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered" role="document">
            <div class="modal-content" style="border:none;border-radius:16px;overflow:hidden;box-shadow:0 25px 60px rgba(0,0,0,0.3);">

                <div style="display:flex;background:linear-gradient(135deg,#2a1774,#401ce6);">
                    <div id="viewBlogImageWrapper" style="width:300px;min-height:200px;flex-shrink:0;display:flex;align-items:center;justify-content:center;padding:16px;">
                        <img id="viewBlogImage" src="" alt="" style="max-width:100%;max-height:200px;border-radius:6px;display:none;box-shadow:0 4px 20px rgba(0,0,0,0.3);">
                        <div id="viewBlogNoImage" style="text-align:center;">
                            <i class="fas fa-image" style="font-size:3.5rem;color:rgba(255,255,255,0.15);"></i>
                        </div>
                    </div>
                    <div style="flex:1;padding:24px 24px 24px 4px;display:flex;flex-direction:column;justify-content:center;">
                        <div style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:10px;align-self:flex-start;">
                            <span id="viewBlogCategory" style="display:inline-block;background:rgba(255,255,255,0.15);backdrop-filter:blur(8px);color:#fff;font-size:0.7rem;font-weight:700;text-transform:uppercase;letter-spacing:0.5px;padding:3px 12px;border-radius:50px;border:1px solid rgba(255,255,255,0.25);"></span>
                            <span id="viewBlogSubCategory" style="display:none;background:rgba(181,102,214,0.3);backdrop-filter:blur(8px);color:#fff;font-size:0.7rem;font-weight:700;text-transform:uppercase;letter-spacing:0.5px;padding:3px 12px;border-radius:50px;border:1px solid rgba(181,102,214,0.4);"></span>
                        </div>
                        <h2 id="viewBlogModalLabel" style="font-size:1.2rem;font-weight:700;color:#fff;margin:0 0 8px 0;line-height:1.4;text-shadow:0 2px 6px rgba(0,0,0,0.3);"></h2>
                    </div>
                    <button type="button" data-dismiss="modal" style="position:absolute;top:10px;right:12px;width:30px;height:30px;border-radius:50%;border:none;background:rgba(0,0,0,0.25);color:#fff;font-size:1.2rem;display:flex;align-items:center;justify-content:center;cursor:pointer;opacity:0.7;">&times;</button>
                </div>

                <div style="max-height:40vh;overflow-y:auto;padding:20px 28px 24px;background:#fafbfc;">
                    <div id="viewBlogDescription" class="view-blog-description" style="font-size:0.95rem;line-height:1.85;color:#374151;"></div>

                    <hr style="margin:20px 0;border-color:#e5e7eb;">

                    <div>
                        <h6 style="font-weight:700;color:#1a1a2e;margin-bottom:12px;font-size:0.9rem;text-transform:uppercase;letter-spacing:0.3px;">SEO Information</h6>
                        <div style="background:#fff;border:1px solid #e5e7eb;border-radius:8px;padding:16px;">
                            <div style="margin-bottom:10px;">
                                <strong style="font-size:0.8rem;color:#6b7280;text-transform:uppercase;letter-spacing:0.3px;">Meta Title</strong>
                                <p id="viewBlogMetaTitle" style="margin:4px 0 0 0;color:#374151;font-size:0.9rem;">N/A</p>
                            </div>
                            <div style="margin-bottom:10px;">
                                <strong style="font-size:0.8rem;color:#6b7280;text-transform:uppercase;letter-spacing:0.3px;">Meta Description</strong>
                                <p id="viewBlogMetaDescription" style="margin:4px 0 0 0;color:#374151;font-size:0.9rem;">N/A</p>
                            </div>
                            <div>
                                <strong style="font-size:0.8rem;color:#6b7280;text-transform:uppercase;letter-spacing:0.3px;">Meta Keywords</strong>
                                <p id="viewBlogMetaKeywords" style="margin:4px 0 0 0;color:#374151;font-size:0.9rem;">N/A</p>
                            </div>
                        </div>
                    </div>
                </div>

            </div>
        </div>
    </div>

    <!-- Image Preview Modal -->
    <div class="modal fade" id="imagePreviewModal" tabindex="-1" role="dialog" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content" style="border:none;background:transparent;box-shadow:none;">
                <div class="text-right mb-2">
                    <button type="button" class="btn btn-sm btn-dark" data-dismiss="modal"><i class="fas fa-times"></i></button>
                </div>
                <img id="imagePreviewSrc" src="" alt="Preview" style="width:100%;border-radius:8px;box-shadow:0 10px 40px rgba(0,0,0,0.3);">
            </div>
        </div>
    </div>

    <!-- Delete Confirmation Modal -->
    <div class="modal fade" id="deleteBlogModal" tabindex="-1" role="dialog" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered" role="document">
            <div class="modal-content" style="border:none;border-radius:16px;box-shadow:0 20px 60px rgba(0,0,0,0.2);">
                <div class="modal-body text-center" style="padding:40px 32px 32px;">
                    <div style="width:64px;height:64px;border-radius:50%;background:#fff0f0;display:flex;align-items:center;justify-content:center;margin:0 auto 16px;">
                        <i class="fas fa-trash-alt" style="font-size:1.5rem;color:#e74c3c;"></i>
                    </div>
                    <h5 style="font-weight:700;color:#212529;margin-bottom:8px;">Delete Blog</h5>
                    <p style="color:#6c757d;font-size:0.9rem;margin-bottom:24px;">Are you sure you want to delete this blog? This action cannot be undone.</p>
                    <div style="display:flex;gap:10px;justify-content:center;">
                        <button type="button" class="btn" data-dismiss="modal" style="border:1px solid #dee2e6;color:#495057;font-weight:600;padding:8px 20px;border-radius:8px;">Cancel</button>
                        <button type="button" id="confirmDeleteBtn" class="btn" style="background:#e74c3c;color:#fff;font-weight:600;padding:8px 24px;border-radius:8px;">Delete</button>
                    </div>
                </div>
            </div>
        </div>
    </div>

@endsection

@section('css')
<link href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap4.min.css" rel="stylesheet">
<style>
    .ck-editor__editable_inline {
        min-height: 220px;
    }
    .ck.ck-balloon-panel {
        z-index: 1060 !important;
    }
    #blogsTable th,
    #blogsTable td {
        border-left: 1px solid #dee2e6 !important;
        border-bottom: 1px solid #dee2e6 !important;
    }

    /* Modal right side positioning */
    .modal-right {
        margin-right: 0;
        margin-left: auto;
        margin-top: 0;
    }
    @media (min-width: 576px) {
        .modal-right {
            margin-right: 0;
            margin-left: auto;
            margin-top: 0;
        }
    }
    .modal-dialog {
        margin-top: 0;
    }

    /* ===== View Blog Description Styles ===== */
    .view-blog-description { font-size:0.95rem; line-height:1.85; color:#374151; }
    .view-blog-description p { margin-bottom: 1rem; }
    .view-blog-description h1, .view-blog-description h2,
    .view-blog-description h3, .view-blog-description h4 {
        color: #1a1a2e; font-weight: 700; margin-top: 1.4rem; margin-bottom: 0.6rem;
    }
    .view-blog-description img { max-width: 100%; border-radius: 8px; box-shadow: 0 4px 16px rgba(0,0,0,0.1); }
    .view-blog-description blockquote {
        border-left: 4px solid #17a2b8; padding: 12px 20px;
        background: linear-gradient(135deg, #f0f9fb, #e8f4f8);
        border-radius: 0 8px 8px 0; color: #1a1a2e; font-style: italic; margin: 1.2rem 0;
    }
</style>
@endsection

@section('js')
<script src="https://cdn.jsdelivr.net/npm/@ckeditor/ckeditor5-build-classic@41.4.2/build/ckeditor.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap4.min.js"></script>
    <script>
        let addDescriptionEditor = null;
        let editDescriptionEditor = null;

        function Base64UploadAdapterPlugin(editor) {
            editor.plugins.get('FileRepository').createUploadAdapter = function(loader) {
                return {
                    upload: function() {
                        return loader.file.then(function(file) {
                            return new Promise(function(resolve, reject) {
                                const reader = new FileReader();
                                reader.onload = function() {
                                    resolve({ default: reader.result });
                                };
                                reader.onerror = function(error) {
                                    reject(error);
                                };
                                reader.onabort = function() {
                                    reject();
                                };
                                reader.readAsDataURL(file);
                            });
                        });
                    },
                    abort: function() {}
                };
            };
        }

        function isEditorEmpty(html) {
            if (!html) return true;
            const trimmed = html.trim();
            if (trimmed === '' || trimmed === '<p></p>' || trimmed === '<p>&nbsp;</p>') return true;
            const temp = document.createElement('div');
            temp.innerHTML = trimmed;
            const hasMedia = temp.querySelector('img, figure, iframe, video, table, hr');
            return !hasMedia && temp.textContent.replace(/\u00a0/g, '').trim() === '';
        }

        function bindEditorFormSubmit(formSelector, fieldSelector, getEditor) {
            $(formSelector).on('submit', function(e) {
                const editor = getEditor();
                const description = editor ? editor.getData() : $(fieldSelector).val();
                if (isEditorEmpty(description)) {
                    e.preventDefault();
                    alert('Please enter a description for the blog.');
                    if (editor) {
                        editor.editing.view.focus();
                    } else {
                        $(fieldSelector).focus();
                    }
                    return false;
                }
                if (editor) {
                    editor.updateSourceElement();
                }
                $(fieldSelector).val(description);
            });
        }

        function createBlogEditor(selector, placeholder, onReady) {
            const el = document.querySelector(selector);
            if (!el || typeof ClassicEditor === 'undefined') return;
            ClassicEditor.create(el, {
                placeholder: placeholder,
                extraPlugins: [Base64UploadAdapterPlugin]
            }).then(function(editor) {
                onReady(editor);
            }).catch(function(error) {
                console.error('CKEditor initialization error for ' + selector + ':', error);
            });
        }

        // Initialize DataTables with AJAX
        $(document).ready(function() {
            // Allow CKEditor 5 balloon inputs (e.g. Link URL) to receive focus inside Bootstrap 4 modals
            if ($.fn.modal && $.fn.modal.Constructor) {
                $.fn.modal.Constructor.prototype._enforceFocus = function() {
                    var modal = this;
                    $(document).off('focusin.bs.modal').on('focusin.bs.modal', function(e) {
                        if (document !== e.target && modal._element !== e.target && !$(modal._element).has(e.target).length && !$(e.target).closest('.ck').length) {
                            modal._element.focus();
                        }
                    });
                };
            }
            let table = $('#blogsTable').DataTable({
                "processing": true,
                "serverSide": false,
                "deferLoading": 0, // Do not show any rows until data is loaded via AJAX
                "ajax": {
                    "url": "{{ route('blogs.admin.data') }}",
                    "type": "GET",
                    "cache": false
                },
                "columns": [
                    { "data": null, "name": "SI" },
                    { "data": "title" },
                    { "data": "category" },
                    { "data": "image", "name": "Image" },
                    { "data": "id" }
                ],
                "columnDefs": [
                    {
                        "targets": 0,
                        "orderable": false
                    },
                    {
                        "targets": 2,
                        "render": function(data, type, row) {
                            return '<span class="badge badge-info">' + data + '</span>';
                        }
                    },
                    {
                        "targets": 3,
                        "orderable": false,
                        "render": function(data, type, row) {
                            if (data) {
                                return '<a href="javascript:void(0)" class="blog-image-thumb" data-image="' + data + '"><img src="' + data + '" alt="Blog Image" style="width:60px;height:40px;object-fit:cover;border-radius:4px;cursor:pointer;"></a>';
                            }
                            return '<div style="width:60px;height:40px;background:#f1f3f5;border-radius:4px;display:flex;align-items:center;justify-content:center;color:#adb5bd;"><i class="fas fa-image"></i></div>';
                        }
                    },
                    {
                        "targets": 4,
                        "orderable": false,
                        "render": function(data, type, row) {
                            let viewBtn = '<button type="button" class="btn btn-sm btn-info view-blog-btn" data-id="' + data + '" title="View"><i class="fas fa-eye"></i></button> ';
                            let editBtn = '<button type="button" class="btn btn-sm btn-warning edit-blog-btn" data-id="' + data + '" title="Edit"><i class="fas fa-edit"></i></button> ';
                            let deleteBtn = '<button type="button" class="btn btn-sm btn-danger delete-blog-btn" data-id="' + data + '" title="Delete"><i class="fas fa-trash"></i></button>';
                            return viewBtn + editBtn + deleteBtn;
                        }
                    }
                ],
                "pageLength": 10,
                "order": [[2, "asc"]]
            });



        // Show table once data is loaded for the first time
        table.on('xhr', function() { $('#blogsTable').show(); });

        // Re-number SI column after each draw (sort, page, etc.)
        table.on('draw.dt', function() {
            var api = $(this).DataTable();
            var pageInfo = api.page.info();
            var rows = api.rows({page: 'current', order: 'current'}).nodes();
            $(rows).each(function(i) {
                $('td:eq(0)', this).text(pageInfo.start + i + 1);
            });
        });

        // Handle view button click — fetch blog data and open modal
        $(document).on('click', '.view-blog-btn', function() {
            let blogId = $(this).data('id');
            $.ajax({
                url: '/admin/blogs/' + blogId + '/show',
                type: 'GET',
                success: function(blog) {
                    $('#viewBlogModalLabel').text(blog.title);
                    $('#viewBlogCategory').text(blog.category);
                    if (blog.sub_category) {
                        $('#viewBlogSubCategory').text(blog.sub_category).show();
                    } else {
                        $('#viewBlogSubCategory').hide();
                    }
                    $('#viewBlogDescription').html(blog.description);
                    $('#viewBlogMetaTitle').text(blog.meta_title || 'N/A');
                    $('#viewBlogMetaDescription').text(blog.meta_description || 'N/A');
                    $('#viewBlogMetaKeywords').text(blog.meta_keywords || 'N/A');
                    if (blog.image) {
                        $('#viewBlogImage').attr('src', blog.image).show();
                        $('#viewBlogNoImage').hide();
                    } else {
                        $('#viewBlogImage').hide();
                        $('#viewBlogNoImage').show();
                    }
                    $('#viewBlogModal').modal('show');
                },
                error: function() {
                    alert('Failed to load blog details.');
                }
            });
        });

        // Handle image thumbnail click
        $(document).on('click', '.blog-image-thumb', function() {
            var src = $(this).data('image');
            $('#imagePreviewSrc').attr('src', src);
            $('#imagePreviewModal').modal('show');
        });

        // Load sub-categories for a given category into a select element
        window.loadSubCategories = function(categoryId, targetSelectId, selectedSubCategoryId) {
            var $select = $('#' + targetSelectId);
            $select.html('<option value="">-- Select Sub Category --</option>');
            if (!categoryId) return;
            $.ajax({
                url: '{{ url('/admin/blogs/sub-categories') }}/' + categoryId,
                type: 'GET',
                success: function(data) {
                    $.each(data, function(i, sc) {
                        $select.append('<option value="' + sc.id + '">' + sc.name + '</option>');
                    });
                    if (selectedSubCategoryId) {
                        $select.val(selectedSubCategoryId);
                    }
                }
            });
        };

        // Handle edit button click — fetch blog data and populate shared edit modal
        $(document).on('click', '.edit-blog-btn', function() {
            let blogId = $(this).data('id');
            $.ajax({
                url: '{{ url('/admin/blogs') }}/' + blogId + '/show',
                type: 'GET',
                success: function(blog) {
                    $('#editBlogForm').attr('action', '{{ url('/admin/blogs') }}/' + blog.id);
                    $('#edit_category_id').val(blog.category_id);
                    loadSubCategories(blog.category_id, 'edit_sub_category_id', blog.sub_category_id);
                    $('#edit_title').val(blog.title);
                    $('#edit_image').val('');
                    $('#edit_image').next('.custom-file-label').text('Choose file');
                    if (blog.image) {
                        $('#editCurrentImage').attr('src', blog.image).attr('alt', blog.title);
                        $('#editCurrentImageWrapper').show();
                    } else {
                        $('#editCurrentImage').attr('src', '');
                        $('#editCurrentImageWrapper').hide();
                    }
                    if (editDescriptionEditor) {
                        editDescriptionEditor.setData(blog.description || '');
                    } else {
                        $('#edit_description').val(blog.description || '');
                    }
                    $('#edit_meta_title').val(blog.meta_title || '');
                    $('#edit_meta_keywords').val(blog.meta_keywords || '');
                    $('#edit_meta_description').val(blog.meta_description || '');
                    $('#editBlogModal').modal('show');
                },
                error: function() {
                    alert('Failed to load blog details.');
                }
            });
        });

        // Handle delete button click
        $(document).on('click', '.delete-blog-btn', function() {
            let blogId = $(this).data('id');
            $('#confirmDeleteBtn').data('blog-id', blogId);
            $('#deleteBlogModal').modal('show');
        });

        // Handle confirm delete
        $(document).on('click', '#confirmDeleteBtn', function() {
            let blogId = $(this).data('blog-id');
            $.ajax({
                url: '/admin/blogs/' + blogId,
                type: 'DELETE',
                headers: {
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                },
                success: function(response) {
                    $('#deleteBlogModal').modal('hide');
                    location.reload();
                },
                error: function(error) {
                    alert('Error deleting blog!');
                }
            });
        });

        // Sync CKEditor data to underlying textarea before form submission
        bindEditorFormSubmit('#addBlogForm', '#description', function() {
            return addDescriptionEditor;
        });

        // Reload table when modal is closed
        $(document).on('hidden.bs.modal', '.modal', function() {
            if($(this).attr('id') === 'addBlogModal') {
                table.ajax.reload();
                document.getElementById('addBlogForm').reset();
                if (addDescriptionEditor) {
                    addDescriptionEditor.setData('');
                }
            }
        });
    });

    // Custom file input label update
    document.querySelectorAll('input[type="file"]').forEach(function(input) {
        input.addEventListener('change', function(e) {
            let fileName = e.target.files[0]?.name || 'Choose file';
            let label = e.target.nextElementSibling;
            if(label) label.textContent = fileName;
        });
    });

    // Initialize CKEditor 5 on Add and Edit description fields
    createBlogEditor('#description', 'Enter blog description', function(editor) {
        addDescriptionEditor = editor;
    });
    createBlogEditor('#edit_description', 'Enter blog description', function(editor) {
        editDescriptionEditor = editor;
    });

    // Form validation for Edit Blog modal
    bindEditorFormSubmit('#editBlogForm', '#edit_description', function() {
        return editDescriptionEditor;
    });
</script>
@endsection
