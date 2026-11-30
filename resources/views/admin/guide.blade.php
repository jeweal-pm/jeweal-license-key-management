@extends('layouts.admin')
@section('title', 'คู่มือภาษาไทย')
@section('content')
<div class="mb-4">
    <div class="small text-uppercase text-success fw-semibold mb-2">คู่มือผู้ดูแลระบบ</div>
    <h1 class="h2 page-title mb-1">เริ่มใช้งาน License Desk</h1>
    <p class="text-secondary mb-0">อธิบายเมนู ขั้นตอน และความหมายของช่องกรอกในระบบ เรียงตามการใช้งานจริง</p>
</div>

<div class="alert alert-info border-0 shadow-sm mb-4">
    <strong>ตอบคำถาม Seat change:</strong> คือจำนวนสิทธิ์ที่เพิ่มหรือลดในโควตาของบริษัท ไม่ใช่การเปลี่ยนสถานะ license และไม่ใช่จำนวนผู้ใช้ที่กำลังออนไลน์
    ใส่เลขบวกเพื่อเพิ่มสิทธิ์ เช่น <code>+5</code> หรือเลขลบเพื่อลด เช่น <code>-2</code> ระบบจะไม่ยอมให้ลดต่ำกว่าจำนวนที่ถูกจองหรือใช้อยู่
</div>

<div class="panel-card p-3 p-lg-4">
    <ul class="nav nav-pills gap-2 flex-nowrap overflow-auto pb-2 mb-4" id="guide-tabs" role="tablist">
        <li class="nav-item" role="presentation"><button class="nav-link active text-nowrap" id="guide-start-tab" data-bs-toggle="tab" data-bs-target="#guide-start" type="button" role="tab" aria-controls="guide-start" aria-selected="true">เริ่มต้น</button></li>
        <li class="nav-item" role="presentation"><button class="nav-link text-nowrap" id="guide-overview-tab" data-bs-toggle="tab" data-bs-target="#guide-overview" type="button" role="tab" aria-controls="guide-overview" aria-selected="false">ภาพรวม</button></li>
        <li class="nav-item" role="presentation"><button class="nav-link text-nowrap" id="guide-companies-tab" data-bs-toggle="tab" data-bs-target="#guide-companies" type="button" role="tab" aria-controls="guide-companies" aria-selected="false">บริษัท / Seats</button></li>
        <li class="nav-item" role="presentation"><button class="nav-link text-nowrap" id="guide-licenses-tab" data-bs-toggle="tab" data-bs-target="#guide-licenses" type="button" role="tab" aria-controls="guide-licenses" aria-selected="false">Licenses</button></li>
        <li class="nav-item" role="presentation"><button class="nav-link text-nowrap" id="guide-orders-tab" data-bs-toggle="tab" data-bs-target="#guide-orders" type="button" role="tab" aria-controls="guide-orders" aria-selected="false">คำสั่งซื้อ / ชำระเงิน</button></li>
        <li class="nav-item" role="presentation"><button class="nav-link text-nowrap" id="guide-audit-tab" data-bs-toggle="tab" data-bs-target="#guide-audit" type="button" role="tab" aria-controls="guide-audit" aria-selected="false">Audit</button></li>
        <li class="nav-item" role="presentation"><button class="nav-link text-nowrap" id="guide-settings-tab" data-bs-toggle="tab" data-bs-target="#guide-settings" type="button" role="tab" aria-controls="guide-settings" aria-selected="false">ตั้งค่าความปลอดภัย</button></li>
        <li class="nav-item" role="presentation"><button class="nav-link text-nowrap" id="guide-tenant-tab" data-bs-toggle="tab" data-bs-target="#guide-tenant" type="button" role="tab" aria-controls="guide-tenant" aria-selected="false">Company Portal</button></li>
        <li class="nav-item" role="presentation"><button class="nav-link text-nowrap" id="guide-terms-tab" data-bs-toggle="tab" data-bs-target="#guide-terms" type="button" role="tab" aria-controls="guide-terms" aria-selected="false">คำศัพท์ / ข้อควรรู้</button></li>
    </ul>

    <div class="tab-content" id="guide-tab-content">
        <section class="tab-pane fade show active" id="guide-start" role="tabpanel" aria-labelledby="guide-start-tab" tabindex="0">
            <h2 class="h4">เริ่มใช้งานครั้งแรก</h2>
            <ol class="mb-4">
                <li class="mb-2">เข้า <a href="{{ route('login') }}">หน้าเข้าสู่ระบบผู้ดูแล</a> ด้วยอีเมลและรหัสผ่านของบัญชีที่ Platform Owner สร้างไว้</li>
                <li class="mb-2">กรอกรหัส 6 หลักจากแอป Authenticator ในหน้าถัดไป ระบบกำหนดให้ยืนยัน MFA ทุกครั้งที่เข้าสู่ระบบ</li>
                <li class="mb-2">ไปที่ <strong>Companies → Register company</strong> เพื่อเพิ่มบริษัทลูกค้า</li>
                <li class="mb-2">เปิดบริษัทที่เพิ่งสร้าง กรอกเหตุผล แล้วกด <strong>Verify company</strong></li>
                <li class="mb-2">ในหน้ารายละเอียดบริษัท เพิ่ม <strong>Managed GMS instance</strong> ก่อน เพื่อให้ช่องเลือก instance ในหน้าออก license มีรายการ</li>
                <li>เพิ่ม Seat entitlement ให้บริษัท หรือสร้างคำสั่งซื้อและยืนยันยอดเงินจริงก่อน จากนั้นจึงออก license</li>
            </ol>
            <div class="alert alert-warning mb-0"><strong>ถ้ายังไม่มีบัญชีผู้ดูแล:</strong> สร้าง root ได้จาก terminal ด้วย <code>php artisan app:bootstrap-root อีเมล "ชื่อผู้ดูแล"</code> คำสั่งจะถามรหัสผ่านและแสดง MFA enrollment URI หนึ่งครั้ง สำหรับ Docker ให้รันผ่าน <code>docker compose -f docker-compose.test.yml exec app ...</code> โดยอีเมลคือ username ส่วนชื่อในเครื่องหมายคำพูดเป็นชื่อแสดง ไม่ใช่รหัสผ่าน</div>
        </section>

        <section class="tab-pane fade" id="guide-overview" role="tabpanel" aria-labelledby="guide-overview-tab" tabindex="0">
            <h2 class="h4">Overview — ภาพรวมระบบ</h2>
            <p>หน้านี้สรุปจำนวนบริษัท บริษัทที่ Active, Managed instances, จำนวน license และคิวรอตรวจการชำระเงิน</p>
            <div class="table-responsive"><table class="table table-sm align-middle"><thead><tr><th>ตัวเลข</th><th>ความหมาย</th></tr></thead><tbody>
                <tr><td>Companies</td><td>จำนวนบริษัทลูกค้าทั้งหมด และจำนวนที่ Active</td></tr>
                <tr><td>Managed instances</td><td>ระบบ GMS ที่ผู้ดูแลลงทะเบียนไว้กับบริษัท</td></tr>
                <tr><td>Licenses</td><td>จำนวน license ทั้งหมด และรายการ Pending ที่ยังรอเปิดใช้งาน</td></tr>
                <tr><td>Seat capacity</td><td>จำนวน Seat ที่ถูกจัดสรร เทียบกับ Seat ที่บริษัทได้รับสิทธิ์</td></tr>
                <tr><td>Payment review queue</td><td>รายการเงินที่ยังรอฝ่ายการเงินตรวจสอบยอดที่เข้าจริง</td></tr>
                <tr><td>Recent activity</td><td>กิจกรรมล่าสุดที่บันทึกลง Audit history</td></tr>
            </tbody></table></div>
            <p class="mb-0">ปุ่ม <strong>Add company</strong> เริ่มเพิ่มบริษัท และ <strong>Issue a license</strong> ใช้ออก license ให้ผู้ใช้โดยตรงตามสิทธิ์ของบัญชี</p>
        </section>

        <section class="tab-pane fade" id="guide-companies" role="tabpanel" aria-labelledby="guide-companies-tab" tabindex="0">
            <h2 class="h4">Companies — บริษัท, Managed instances และ Seat change</h2>
            <h3 class="h6 mt-4">ลงทะเบียนบริษัท</h3>
            <div class="table-responsive"><table class="table table-sm"><thead><tr><th>ช่อง</th><th>กรอกอะไร</th></tr></thead><tbody>
                <tr><td>Company code</td><td>รหัสบริษัทภายใน ต้องไม่ซ้ำ ใช้ตัวอักษร ตัวเลข ขีดกลาง หรือขีดล่าง เช่น <code>ACME-TH</code></td></tr>
                <tr><td>Display name</td><td>ชื่อย่อ/ชื่อที่ต้องการให้แสดงในระบบ</td></tr>
                <tr><td>Legal name</td><td>ชื่อนิติบุคคลตามเอกสาร</td></tr>
                <tr><td>Billing contact email</td><td>อีเมลติดต่อด้านใบแจ้งหนี้ ไม่บังคับ และไม่ใช่อีเมลล็อกอินของผู้ใช้ GMS</td></tr>
            </tbody></table></div>
            <p>บริษัทใหม่มีสถานะ <strong>Pending verification</strong> และเริ่มต้นที่ 0 Seats ต้องเปิดหน้าบริษัท กรอก <strong>Verification reason</strong> ว่าตรวจสอบอะไรแล้ว แล้วกด Verify ก่อนเพิ่ม instance</p>
            <h3 class="h6 mt-4">เพิ่ม Managed GMS instance</h3>
            <div class="table-responsive"><table class="table table-sm"><thead><tr><th>ช่อง</th><th>กรอกอะไร</th></tr></thead><tbody>
                <tr><td>Instance ID</td><td>รหัสอ้างอิงของ GMS instance ต้องไม่ซ้ำทั้งระบบ ใช้ตัวอักษร/ตัวเลข/ขีด เช่น <code>acme-prod</code> ต้องตั้งให้ตรงกับการเชื่อมต่อจาก GMS</td></tr>
                <tr><td>Display name</td><td>ชื่อที่คนอ่านเข้าใจ เช่น <code>Acme Production</code></td></tr>
                <tr><td>Customer reference</td><td>เลขอ้างอิงภายในลูกค้าหรือสัญญา ไม่บังคับ</td></tr>
                <tr><td>Allowed IP</td><td>ไม่บังคับ รองรับ IPv4/IPv6 ถ้ากำหนด ระบบจะรับ Instance API requests จาก IP นี้เท่านั้น แก้หรือเอาข้อจำกัดออกได้ในตาราง Managed GMS instances</td></tr>
            </tbody></table></div>
            <p>ถ้าแอปอยู่หลัง reverse proxy ให้กำหนด IP/CIDR ของ proxy จริงใน <code>TRUSTED_PROXIES</code> ก่อน ระบบจะอ่าน client IP จาก proxy ที่เชื่อถือเท่านั้น</p>
            <div class="alert alert-warning">เมื่อบันทึก ระบบแสดง <code>LICENSE_INSTANCE_API_KEY</code> เพียงครั้งเดียว ให้เก็บใน secret manager ของ GMS ห้ามส่งให้ผู้ใช้หรือวางใน browser หากลืมคัดลอก ให้กลับหน้าบริษัทแล้วกด <strong>Reissue API key</strong> ที่แถว instance นั้น ระบบจะยกเลิก key เดิมทันทีและแสดงค่าใหม่ครั้งเดียว</div>
            <h3 class="h6 mt-4">Seat change คืออะไร</h3>
            <p>Seat คือโควตาสำหรับ license หนึ่งรายการต่อผู้ใช้ใน Managed instance ของบริษัทเดียวกัน ทุก instance ของบริษัทใช้โควตากองกลางร่วมกัน</p>
            <ul><li><strong>เลขบวก</strong> เพิ่มโควตา เช่น <code>5</code> คือเพิ่ม 5 Seats</li><li><strong>เลขลบ</strong> ลดโควตา เช่น <code>-2</code> คือลด 2 Seats แต่ยอดใหม่ห้ามต่ำกว่า Seats ที่ถูกจองหรือใช้อยู่</li><li><strong>Reason</strong> ใส่เหตุผล/เลขอ้างอิงอนุมัติทุกครั้ง</li><li><strong>Operation key</strong> ระบบสร้าง UUID ให้อัตโนมัติ ใช้ป้องกันการบันทึกรายการซ้ำ ไม่ต้องแก้</li></ul>
            <p><strong>ตัวอย่าง:</strong> บริษัทมี Entitled 10, Allocated 7, Available 3 ถ้า Seat change เป็น <code>+5</code> จะได้ Entitled 15 และ Available 8 ถ้าจะลดเหลือ 6 ระบบจะปฏิเสธเพราะยังจัดสรรอยู่ 7</p>
            <h3 class="h6 mt-4">Provision company Super Admin</h3>
            <p>ใช้ตั้งผู้ดูแลฝั่งลูกค้าหลังตรวจตัวตนกับ GMS identity provider แล้วเท่านั้น</p>
            <div class="table-responsive"><table class="table table-sm"><thead><tr><th>ช่อง</th><th>ความหมาย</th></tr></thead><tbody>
                <tr><td>Verified provider subject</td><td>รหัส Subject ที่ยืนยันจาก identity provider ของ GMS ไม่ใช่ชื่อที่ผู้ใช้พิมพ์เอง</td></tr>
                <tr><td>Login email / Display name</td><td>อีเมลล็อกอินและชื่อแสดงของ Super Admin ฝั่งลูกค้า</td></tr>
                <tr><td>Verification notes</td><td>บันทึกว่าตรวจสอบและอนุมัติจากอะไร อย่างน้อย 10 ตัวอักษร</td></tr>
                <tr><td>Authenticator code</td><td>รหัส MFA 6 หลักของผู้ดูแลแพลตฟอร์มที่กำลังทำรายการ</td></tr>
            </tbody></table></div>
            <p class="mb-0">การเข้าสู่ portal ใช้ GMS SSO ไม่มีการตั้งรหัสผ่านลูกค้าในระบบนี้ ฟังก์ชันนี้จะใช้งานได้เมื่อกำหนดค่า GMS issuer, public key, audience และ SSO callback แล้ว</p>
        </section>

        <section class="tab-pane fade" id="guide-licenses" role="tabpanel" aria-labelledby="guide-licenses-tab" tabindex="0">
            <h2 class="h4">Licenses — ค้นหา ออก และจัดการสิทธิ์</h2>
            <h3 class="h6 mt-4">ค้นหาในรายการ Licenses</h3><p>ช่องค้นหารองรับอีเมล GMS, ชื่อบริษัท หรือ Instance ID; ตัวกรอง Status เลือก Pending, Active, Suspended หรือ Revoked ได้</p>
            <h3 class="h6 mt-4">Issue a user license — ความหมายของแต่ละช่อง</h3>
            <div class="table-responsive"><table class="table table-sm"><thead><tr><th>ช่อง</th><th>กรอกอย่างไร</th></tr></thead><tbody>
                <tr><td>Managed instance</td><td>เลือก instance สถานะ Active ของบริษัทที่ Active ถ้าไม่มีตัวเลือก ให้ลงทะเบียนบริษัท ยืนยันบริษัท และเพิ่ม instance ก่อน</td></tr>
                <tr><td>GMS login email</td><td>อีเมลที่ผู้ใช้ใช้ล็อกอิน GMS ต้องตรงกัน ไม่ใช่อีเมลฝ่ายบัญชี</td></tr>
                <tr><td>License type</td><td><strong>Paid</strong> สำหรับสิทธิ์ที่ซื้อแล้ว, <strong>Trial</strong> สำหรับทดลองใช้ ผู้ใช้/instance เดิมใช้ Trial ซ้ำไม่ได้</td></tr>
                <tr><td>Starts at / Expires at</td><td>วันเริ่มและวันหมดอายุ ระบบจัดเก็บเวลาเป็น UTC ตรวจช่วงวันที่ให้วันหมดอายุอยู่หลังวันเริ่ม</td></tr>
                <tr><td>Issuance reason</td><td>เหตุผลการออก เช่น เลขคำสั่งซื้อหรือการอนุมัติ ต้องกรอก</td></tr>
                <tr><td>Internal note</td><td>บันทึกภายใน ไม่ส่งให้ผู้ใช้ ไม่บังคับ</td></tr>
                <tr><td>Idempotency key</td><td>รหัสป้องกันการส่งคำขอซ้ำ ระบบสร้างให้อัตโนมัติ</td></tr>
            </tbody></table></div>
            <p>ระบบจะส่ง activation key เมื่อเปิด <strong>Activation email</strong> ใน Security settings; หากปิดไว้ คีย์จะถูกเก็บแบบเข้ารหัสและเข้าคิวได้ไม่เกิน 24 ชั่วโมง เมื่อเปิดส่งเมล ระบบจะส่งคีย์คิวที่ยังใช้ได้ให้โดยอัตโนมัติ Docker ทดสอบใช้ Mailpit ให้เปิดดูอีเมลที่ <code>http://localhost:8025</code>; ส่วนคีย์เต็มจะไม่แสดงซ้ำบนหน้าเว็บ</p>
            <h3 class="h6 mt-4">Manage license</h3>
            <ul><li><strong>Activate / restore:</strong> ผู้ดูแลเปิดใช้หรือคืนสถานะ Pending/Suspended เป็น Active ได้ เฉพาะ license ที่อยู่ในช่วงวันใช้งานและยังมี Seat จองอยู่ การเปิดใช้โดยผู้ดูแลจะยกเลิกคีย์อีเมลที่ค้าง</li><li><strong>Suspend:</strong> ระงับชั่วคราวโดยเก็บ Seat ไว้</li><li><strong>Revoke:</strong> เพิกถอนถาวรและคืน Seat; สถานะ Revoked เปลี่ยนกลับไม่ได้</li><li><strong>Replace pending key:</strong> ออกคีย์ใหม่เฉพาะรายการ Pending คีย์เดิมใช้ไม่ได้</li><li><strong>Reassign:</strong> ย้าย license ไปอีเมลใหม่ โดยใช้ Seat เดิมและวันหมดอายุคงเหลือเท่าเดิม ต้องเปิดอนุญาตใน Security settings ก่อน</li><li><strong>Reason:</strong> ต้องระบุเหตุผลทุก action; Reassign ต้องกรอก Replacement email เพิ่ม</li></ul>
            <p class="mb-0">ทุกบริษัทและ instance ใช้ quota รวมของบริษัทนั้น ใบอนุญาต Pending ก็จอง Seat แล้ว การยกเลิกรายการ Pending จะคืน Seat ให้ Available</p>
        </section>

        <section class="tab-pane fade" id="guide-orders" role="tabpanel" aria-labelledby="guide-orders-tab" tabindex="0">
            <h2 class="h4">Orders &amp; payments — คำสั่งซื้อและตรวจเงิน</h2>
            <p>คำขอซื้อและสลิปไม่เพิ่ม Seat ทันที ต้องตรวจสอบยอดที่เข้าบัญชีจริงก่อน ระบบจึงเพิ่ม entitlement ให้บริษัท</p>
            <h3 class="h6 mt-4">Create staff order</h3>
            <div class="table-responsive"><table class="table table-sm"><thead><tr><th>ช่อง</th><th>ความหมาย/ตัวอย่าง</th></tr></thead><tbody>
                <tr><td>Company</td><td>บริษัท Active ที่เป็นผู้ซื้อ</td></tr>
                <tr><td>Purchase channel</td><td><strong>Bank transfer</strong> หรือ <strong>B2B invoice / purchase order</strong>; Payment gateway ยังปิดไว้เพราะยังไม่ได้เลือกผู้ให้บริการ</td></tr>
                <tr><td>Seats</td><td>จำนวนโควตาที่สั่งซื้อ ต้องเป็นจำนวนเต็มอย่างน้อย 1</td></tr>
                <tr><td>Term months</td><td>อายุสิทธิ์เป็นเดือน 1–120 ไม่บังคับ</td></tr>
                <tr><td>Price per seat (minor units)</td><td>ราคาในหน่วยย่อยของสกุลเงิน เช่น USD 12.50 ให้กรอก <code>1250</code></td></tr>
                <tr><td>Currency</td><td>รหัสสกุลเงิน 3 ตัวอักษรตัวใหญ่ เช่น <code>USD</code>, <code>THB</code></td></tr>
                <tr><td>Order reason / reference</td><td>เหตุผลหรือเอกสารอนุมัติที่อ้างอิงได้</td></tr>
            </tbody></table></div>
            <h3 class="h6 mt-4">Orders &amp; payments: คำขอจากลูกค้าและการทำรายการ</h3>
            <ul><li>คำขอจากลูกค้าสถานะ Submitted: กรอกราคา/Seat, Currency, Term months และเหตุผลหรือเลขอ้างอิง แล้วกด Send quote</li><li>หลังทำ quote แล้วตรวจยอดที่เข้าจริง เลือก Decision เป็น Verified หรือ Rejected</li><li>เมื่อตรวจ Verified ให้กรอก Cleared amount, Currency, Cleared transaction reference และ Reason; Bank/provider เป็นช่องเสริม</li><li>ผู้สร้าง Staff order ห้ามเป็นผู้อนุมัติยอดของ order เดียวกัน ต้องให้ผู้ดูแลอีกคนตรวจแทน</li></ul>
            <div class="alert alert-warning mb-0">ตรวจรายการเดินบัญชี/settlement จากธนาคารโดยตรงก่อนกด Verified การอัปโหลดสลิปอย่างเดียวไม่ถือว่าเงินเข้า และไฟล์สลิปในระบบยังถูกเก็บใน quarantine จนกว่าจะมีขั้นตอนตรวจความปลอดภัย</div>
        </section>

        <section class="tab-pane fade" id="guide-audit" role="tabpanel" aria-labelledby="guide-audit-tab" tabindex="0">
            <h2 class="h4">Audit history — ประวัติการทำรายการ</h2>
            <p>ใช้ดูเวลา UTC, action, ผู้ทำรายการ, บริษัท, ผลลัพธ์ และเหตุผล ใช้ตรวจย้อนหลังเมื่อมีการเปลี่ยน quota, สร้าง/เปลี่ยน license, ตรวจเงิน หรือเปลี่ยนค่าความปลอดภัย</p>
            <p class="mb-0">Audit เป็นประวัติแบบต่อท้าย รายการจะไม่แสดงรหัสผ่าน, activation key, token หรือ credential เต็ม หากต้องตรวจงานให้ค้นหาตามเวลา/บริษัท/ผู้ดำเนินการและอ้างอิงเหตุผล</p>
        </section>

        <section class="tab-pane fade" id="guide-settings" role="tabpanel" aria-labelledby="guide-settings-tab" tabindex="0">
            <h2 class="h4">Security settings — เปิด/ปิดระบบและย้าย license</h2>
            <p><strong>Activation email:</strong> เปิดเมื่อกำหนดค่า SMTP/mail provider แล้ว; ปิดได้เมื่อต้องการหยุดส่งชั่วคราว คีย์ที่พักไว้เข้ารหัสในฐานข้อมูลและส่งได้ภายใน 24 ชั่วโมง หลังจากนั้นระบบจะยกเลิกคีย์เมื่อประมวลผลคิว; เมื่อส่งสำเร็จหรือยกเลิกคีย์ ระบบจะล้างข้อมูลคีย์ที่พักไว้</p>
            <p><strong>Enable license reassignment:</strong> อนุญาตให้ Super Admin ของบริษัทเปลี่ยนอีเมลที่ผูกกับ license โดยใช้ Seat เดิม</p>
            <p>การบันทึกค่าต้องระบุเหตุผลและยืนยัน Authenticator code 6 หลักทุกครั้ง ถ้าเปิดส่งอีเมล ระบบจะแสดงจำนวนคิวที่ส่งสำเร็จ ล้มเหลว หรือหมดอายุ</p>
            <p>ตัวเลือก <strong>Enable license reassignment</strong> อนุญาตให้ Company Super Admin เปลี่ยน license ที่ Active ไปยังอีเมลผู้ใช้ใหม่ โดยคง Seat เดิมและวันหมดอายุเดิม ปิดไว้เป็นค่าเริ่มต้น</p>
            <div class="table-responsive"><table class="table table-sm"><thead><tr><th>ช่อง</th><th>กรอกอย่างไร</th></tr></thead><tbody>
                <tr><td>Enable activation email</td><td>เปิดเมื่อ SMTP/mail provider พร้อมใช้งาน; ปิดเพื่อหยุดส่งชั่วคราว คิวคีย์จะหมดอายุใน 24 ชั่วโมง</td></tr>
                <tr><td>Enable license reassignment</td><td>ติ๊กเพื่อเปิด หรือเอาติ๊กออกเพื่อปิด</td></tr>
                <tr><td>Reason for change</td><td>ระบุเหตุผลและการอนุมัติที่ตรวจสอบย้อนหลังได้</td></tr>
                <tr><td>Authenticator code</td><td>รหัส MFA 6 หลักของผู้ดูแลแพลตฟอร์ม</td></tr>
            </tbody></table></div>
            <p class="mb-0">ทุกครั้งที่บันทึกจะเพิ่ม Revision และเขียน Audit ห้ามเปิดฟังก์ชันนี้ถ้ายังไม่มีนโยบายยืนยันผู้รับใหม่</p>
        </section>

        <section class="tab-pane fade" id="guide-tenant" role="tabpanel" aria-labelledby="guide-tenant-tab" tabindex="0">
            <h2 class="h4">Company Portal — เมนูฝั่งบริษัทลูกค้า</h2>
            <p>ลูกค้าเข้าที่ <code>/tenant/login</code> และลงชื่อเข้าใช้ผ่าน GMS SSO เท่านั้น ผู้ดูแลแพลตฟอร์มต้อง provision Company Super Admin ก่อน ระบบนี้ไม่มีการตั้งรหัสผ่านลูกค้า</p>
            <ul>
                <li><strong>Overview:</strong> ดู Granted, Reserved, Assigned และ Available seats รวมทั้ง license และคำสั่งซื้อล่าสุด</li>
                <li><strong>Licensed users:</strong> ดู license ของบริษัท เพิ่มผู้ใช้ เลือก Managed GMS instance, GMS login email, License type, วันเริ่ม/หมดอายุ และ Internal note; อีเมลต้องตรงกับบัญชีล็อกอิน GMS</li>
                <li><strong>Manage ผู้ใช้:</strong> Replace pending key ใช้เฉพาะ license ที่ยังรอเปิดใช้งาน; Cancel pending คืน Seat; Reassign แสดงเมื่อผู้ดูแลแพลตฟอร์มเปิดการตั้งค่านี้</li>
                <li><strong>Purchase requests:</strong> Request more seats กรอก Seat quantity, Bank transfer หรือ B2B purchase order, Currency 3 ตัว และรายละเอียด/เลข PO เสริม</li>
                <li><strong>อัปโหลดหลักฐาน:</strong> หลังได้รับคำแนะนำชำระเงิน อัปโหลด JPEG/PNG/PDF ไม่เกิน 8 MB เฉพาะคำสั่ง bank transfer ไฟล์เก็บแบบ private และยังไม่ทำให้ Seat เพิ่ม</li>
                <li><strong>Sign out:</strong> ออกจาก Company Portal</li>
            </ul>
            <div class="alert alert-warning mb-0">ถ้าหน้า Tenant แจ้งว่า GMS SSO ยังไม่ตั้งค่า ต้องเชื่อม GMS issuer, public key, audience, origin และ callback ให้เสร็จก่อน ลูกค้าจึงจะเข้าระบบได้</div>
        </section>

        <section class="tab-pane fade" id="guide-terms" role="tabpanel" aria-labelledby="guide-terms-tab" tabindex="0">
            <h2 class="h4">คำศัพท์สำคัญและข้อควรรู้</h2>
            <div class="table-responsive"><table class="table table-sm align-middle"><thead><tr><th>คำ</th><th>ความหมาย</th></tr></thead><tbody>
                <tr><td>Seat / Entitlement</td><td>โควตาจำนวน license ที่บริษัทได้รับสิทธิ์</td></tr>
                <tr><td>Allocated</td><td>Seat ที่ถูกจองให้ license แล้ว รวม Pending และ Active</td></tr>
                <tr><td>Reserved</td><td>จอง Seat แล้ว แต่ผู้ใช้ยังไม่ activate</td></tr>
                <tr><td>Assigned</td><td>ผู้ใช้ activate license แล้ว</td></tr>
                <tr><td>Available</td><td>Entitled − Allocated; จำนวน Seat ที่ยังออก license ได้</td></tr>
                <tr><td>Managed instance</td><td>ระบบ GMS หนึ่งชุดที่บริษัทลงทะเบียนไว้และผูก license ได้</td></tr>
                <tr><td>Activation key</td><td>รหัสครั้งเดียวที่ส่งให้ผู้ใช้ทางอีเมลเพื่อ activate; ระบบเก็บเฉพาะ HMAC และไม่แสดงรหัสเต็มซ้ำ</td></tr>
                <tr><td>UTC</td><td>เขตเวลามาตรฐานที่ใช้บันทึกวันเริ่ม/หมดอายุและ audit</td></tr>
            </tbody></table></div>
            <div class="alert alert-info mb-0"><strong>ข้อจำกัดของระบบทดสอบ:</strong> Docker ใช้ mail log แทนการส่งอีเมลจริง, GMS SSO และ Payment gateway ยังไม่เชื่อม provider, และหลักฐานชำระเงินยังไม่มีหน้า finance สำหรับสแกน/เปิดไฟล์ที่ผ่านการตรวจแล้ว</div>
        </section>
    </div>
</div>
@endsection
