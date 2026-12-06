<?php
return [
 'title'=>'Sao lưu hệ thống',
 'description'=>'Tạo một tệp ZIP tải trực tiếp về máy, gồm mã nguồn website, ảnh/tệp đã tải lên và dữ liệu MySQL. Không lưu ZIP trên hosting.',
 'includes_title'=>'Nội dung sao lưu',
 'includes'=>'website/ — toàn bộ file website đang hoạt động, bao gồm config.php và ảnh hồ sơ; database/database.sql — dữ liệu và cấu trúc các bảng MySQL.',
 'excludes'=>'Không bao gồm những bản sao lưu/cập nhật tạm cũ trong storage/updates hoặc storage/backups, hay thư mục .git.',
 'warning'=>'QUAN TRỌNG: ZIP chứa mật khẩu cấu hình và dữ liệu cá nhân. Chỉ sao lưu qua HTTPS, giữ file ở nơi an toàn và xóa nếu không còn cần. Không gửi ZIP cho người khác.',
 'acknowledge'=>'Tôi hiểu nội dung ZIP có dữ liệu nhạy cảm và muốn tải bản sao về thiết bị của mình.',
 'download'=>'Tạo và tải ZIP (website + MySQL)',
 'limitations'=>'InfinityFree giới hạn tài nguyên. Nếu website có nhiều ảnh hoặc database lớn, quá trình có thể không hoàn tất. Hệ thống dừng trước khi tải nếu vượt giới hạn kiểm tra; khi đó hãy sao lưu file bằng FTP và xuất MySQL bằng phpMyAdmin. Hãy mở ZIP sau khi tải để xác nhận có cả website/ và database/database.sql.',
 'confirm_required'=>'Vui lòng xác nhận trước khi sao lưu.',
 'https_only'=>'Chỉ cho phép tạo bản sao lưu khi sử dụng HTTPS.',
];
