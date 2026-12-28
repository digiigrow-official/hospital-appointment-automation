-- Sample departments and doctors. Edit them from the Doctors page.
INSERT INTO departments (id, name) VALUES (1,'General Medicine'),(2,'Orthopaedics'),(3,'Paediatrics');

INSERT INTO doctors (id, department_id, name, slot_min, per_slot, fee, followup_days, token_prefix) VALUES
 (1,1,'Dr. Sharma',10,1,500,7,'A'),
 (2,2,'Dr. Mehta',15,1,700,14,'B'),
 (3,3,'Dr. Rao',15,1,600,7,'C');

INSERT INTO schedules (doctor_id, weekday, start_time, end_time) VALUES
 (1,1,'10:00','14:00'),(1,2,'10:00','14:00'),(1,3,'10:00','14:00'),(1,4,'10:00','14:00'),(1,5,'10:00','14:00'),(1,6,'10:00','14:00'),
 (1,1,'17:00','19:00'),(1,3,'17:00','19:00'),(1,5,'17:00','19:00'),
 (2,1,'11:00','15:00'),(2,3,'11:00','15:00'),(2,5,'11:00','15:00'),
 (3,2,'09:30','13:00'),(3,4,'09:30','13:00'),(3,6,'09:30','13:00');

INSERT INTO settings (name, value) VALUES
 ('clinic_name','City Care Clinic'),
 ('address_map',''),
 ('reception_phone',''),
 ('owner_phone',''),
 ('review_link',''),
 ('book_days_ahead','7'),
 ('emergency_words','emergency, saans, breathless, breathing, chest pain, seene, heart attack, stroke, behosh, unconscious, accident, bleeding, khoon, सांस, साँस, सीने, बेहोश, खून, दुर्घटना'),
 ('medical_words','kaunsi dawai, konsi dawai, which medicine, dose, report normal, kya ho gaya, treatment');
